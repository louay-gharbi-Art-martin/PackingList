<?php
// src/Controllers/MobileApiController.php

namespace App\Controllers;

use App\Lib\MobileToken;
use App\Lib\Request;
use App\Lib\Response;
use App\Models\ClientPalette;
use App\Models\Colis;
use App\Models\PackingList;
use App\Models\Palette;
use App\Models\Reception;
use App\Models\Site;
use App\Models\User;
use PDO;
use PDOException;

/**
 * API JSON de l'application tablette « PackingListe Réception » (Android, WebView).
 *
 * - Authentification par jeton signé (en-tête Authorization: Bearer …), sans session ni CSRF.
 * - Mêmes règles métier que l'écran web de réception (Reception::scanPalette, getState).
 * - Les scans passent tous par /sync (un ou plusieurs événements) : la tablette les met d'abord
 *   en file locale, ce qui couvre le mode hors réseau. Rejouer un événement déjà traité renvoie « duplicate ».
 */
class MobileApiController extends BaseController
{
    private const LOGIN_ATTEMPTS_THRESHOLD = 5;
    private const LOGIN_ATTEMPTS_WINDOW_MIN = 15;
    private const MAX_EVENTS_PER_SYNC = 200;

    private ?User $user = null;

    // ------------------------------------------------------------------ outils

    private function out(array $data, int $code = 200): Response
    {
        return Response::json($data, $code, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }

    private function error(string $message, int $code, array $extra = []): Response
    {
        return $this->out(['error' => $message] + $extra, $code);
    }

    /** Utilisateur du jeton, ou réponse 401/403. */
    private function requireUser(Request $request, string ...$anyPermission): User|Response
    {
        $token = MobileToken::fromRequest($request);
        $user = $token ? MobileToken::verify($token) : null;
        if (!$user) {
            return $this->error('Session expirée : reconnectez-vous.', 401, ['relogin' => true]);
        }
        if ($anyPermission) {
            $ok = false;
            foreach ($anyPermission as $perm) {
                if ($user->hasPermission($perm)) { $ok = true; break; }
            }
            if (!$ok) return $this->error("Accès refusé : permission manquante (" . implode(' ou ', $anyPermission) . ").", 403);
        }
        return $this->user = $user;
    }

    private function body(Request $request): array
    {
        $json = $request->allJson();
        return is_array($json) ? $json : $request->allPost();
    }

    /** Date de scan envoyée par la tablette (heure locale du serveur), acceptée si plausible. */
    private function clientTime(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) return null;
        $ts = strtotime($value);
        if ($ts === false || $ts > time() + 300 || $ts < time() - 7 * 86400) return null;
        return $value;
    }

    private function userPayload(User $user): array
    {
        $user->loadSite();
        $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $name !== '' ? $name : $user->username,
            'site' => $user->site ? ['code' => $user->site->code, 'name' => $user->site->name] : null,
            'can_close' => $user->hasPermission('reception_close'),
            // Rôle Administrateur : seul compte qui voit les Réglages des applications mobiles.
            'is_admin' => $user->hasRole(\App\Lib\Maintenance::ADMIN_ROLE),
            // Application « Scan palettes »
            'can_scan_colis' => $user->hasPermission('colis_scan'),
            'can_open_palette' => $user->hasPermission('palette_open'),
            'can_close_palette' => $user->hasPermission('palette_close'),
        ];
    }

    // ------------------------------------------------------------------ connexion

    /** GET /api/mobile/ping : test de connexion depuis les Réglages (sans jeton). */
    public function ping(Request $request): Response
    {
        return $this->out(['ok' => true, 'app' => APP_NAME, 'server_time' => date('Y-m-d H:i:s')]);
    }

    /** POST /api/mobile/login {username, password} */
    public function login(Request $request): Response
    {
        $body = $this->body($request);
        $username = trim((string)($body['username'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($username === '' || $password === '') {
            return $this->error("Saisissez l'identifiant et le mot de passe.", 400);
        }

        $ip = (string)($request->server('REMOTE_ADDR', '') ?? '');
        if ($this->countFailedAttempts($username, $ip) >= self::LOGIN_ATTEMPTS_THRESHOLD) {
            return $this->error('Trop de tentatives. Réessayez dans quelques minutes.', 429);
        }

        $user = User::findByUsername($username);
        if (!$user || !$user->is_active || !password_verify($password, $user->password_hash)) {
            $this->recordFailedAttempt($username, $ip);
            return $this->error('Identifiant ou mot de passe incorrect, ou compte inactif.', 401);
        }
        $this->clearFailedAttempts($username, $ip);

        // L'application « Scan palettes » (préparation des palettes des PL) demande colis_scan ;
        // l'application de réception (par défaut) demande reception_scan.
        if (($body['app'] ?? '') === 'packing') {
            if (!$user->hasPermission('colis_scan')) {
                return $this->error("Ce compte n'a pas le droit de scanner des colis (colis_scan).", 403);
            }
        } elseif (!$user->hasPermission('reception_scan')) {
            return $this->error("Ce compte n'a pas le droit de scanner en réception (reception_scan).", 403);
        }

        $issued = MobileToken::issue($user);
        return $this->out([
            'token' => $issued['token'],
            'expires_at' => date('Y-m-d H:i:s', $issued['expires_at']),
            'user' => $this->userPayload($user),
        ]);
    }

    /** GET /api/mobile/me : vérifie le jeton au démarrage de l'application. */
    public function me(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) return $user;
        return $this->out(['user' => $this->userPayload($user)]);
    }

    // ------------------------------------------------------------------ réceptions

    /** GET /api/mobile/receptions : réceptions en cours et PL fermées à réceptionner. */
    public function receptions(Request $request): Response
    {
        $user = $this->requireUser($request, 'reception_scan', 'reception_view');
        if ($user instanceof Response) return $user;

        $rows = Reception::getEligiblePackingLists([]);
        $items = [];
        foreach ($rows as $r) {
            $status = $r['reception_status'] ?? null;
            $items[] = [
                'pl_id' => (int)$r['id'],
                'pl_reference' => $r['reference'],
                'ship_date' => $r['ship_date'],
                'site' => $r['site_code'],
                'site_name' => $r['site_name'],
                'reception_id' => $r['reception_id'] !== null ? (int)$r['reception_id'] : null,
                'status' => $status === null ? 'todo' : $status,
                'nb_palettes' => (int)$r['nb_palettes'],
                'nb_palettes_recues' => (int)$r['nb_palettes_recues'],
                'nb_colis' => (int)$r['nb_colis'],
                'discrepancy_count' => $r['discrepancy_count'] !== null ? (int)$r['discrepancy_count'] : null,
                'closed_at' => $r['closed_at'],
            ];
        }
        return $this->out(['receptions' => $items]);
    }

    /** POST /api/mobile/receptions/start/{plId} : réseau obligatoire. */
    public function start(Request $request, int $plId): Response
    {
        $user = $this->requireUser($request, 'reception_scan');
        if ($user instanceof Response) return $user;

        $pl = PackingList::findById($plId);
        if (!$pl || $pl->status !== 'closed') {
            return $this->error('Seule une Packing List fermée (expédiée) peut être réceptionnée.', 400);
        }
        $reception = Reception::start($plId, $user->id, $user->site_id);
        if (!$reception) {
            return $this->error("Impossible de démarrer la réception de {$pl->reference}.", 500);
        }
        return $this->out($this->statePayload($reception));
    }

    /** GET /api/mobile/receptions/{id} : état complet, préchargé pour le travail hors réseau. */
    public function show(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_scan', 'reception_view');
        if ($user instanceof Response) return $user;

        $reception = Reception::findById($id);
        if (!$reception) return $this->error('Réception introuvable.', 404);
        return $this->out($this->statePayload($reception));
    }

    /**
     * POST /api/mobile/receptions/{id}/sync
     * {events: [{id, type: "palette"|"colis", code, palette_code?, at?}]}
     * Chaque événement est traité dans l'ordre ; le résultat est renvoyé par id.
     */
    public function sync(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_scan');
        if ($user instanceof Response) return $user;

        $reception = Reception::findById($id);
        if (!$reception) return $this->error('Réception introuvable.', 404);
        if ($reception->isClosed()) {
            return $this->error('Réception clôturée : aucun scan possible.', 409, ['closed' => true]);
        }

        $events = $this->body($request)['events'] ?? null;
        if (!is_array($events) || $events === []) return $this->error('Aucun scan à envoyer.', 400);
        if (count($events) > self::MAX_EVENTS_PER_SYNC) {
            return $this->error('Trop de scans dans un envoi (max ' . self::MAX_EVENTS_PER_SYNC . ').', 413);
        }

        $results = [];
        foreach ($events as $ev) {
            if (!is_array($ev)) continue;
            $evId = (string)($ev['id'] ?? '');
            $code = trim((string)($ev['code'] ?? ''));
            $at = $this->clientTime($ev['at'] ?? null);
            try {
                $res = ($ev['type'] ?? '') === 'colis'
                    ? $this->handleColis($reception, $code, trim((string)($ev['palette_code'] ?? '')), $at)
                    : $this->handlePalette($reception, $code, $at);
            } catch (\Throwable $e) {
                error_log("MobileApi::sync R{$id} event {$evId}: " . $e->getMessage());
                $res = ['status' => 'error', 'message' => "Erreur serveur lors de l'enregistrement : réessai automatique."];
                $res['retry'] = true;
            }
            $results[] = ['id' => $evId] + $res;
        }

        return $this->out(['results' => $results] + $this->statePayload(Reception::findById($id) ?? $reception));
    }

    /** POST /api/mobile/receptions/{id}/close {comment} : réseau obligatoire. */
    public function close(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_close');
        if ($user instanceof Response) return $user;

        $reception = Reception::findById($id);
        if (!$reception) return $this->error('Réception introuvable.', 404);

        $comment = trim((string)($this->body($request)['comment'] ?? ''));
        $comment = $comment === '' ? null : mb_substr($comment, 0, 5000);
        $state = Reception::getState($reception);
        if (!Reception::close($id, $user->id, $comment, $state['discrepancy_count'])) {
            return $this->error('Impossible de clôturer la réception (déjà clôturée ?).', 409);
        }
        return $this->out($this->statePayload(Reception::findById($id) ?? $reception));
    }

    // ------------------------------------------------------------------ colisage client (palettes client France)
    // Mêmes règles que l'écran web (ClientPaletteController, Reception::getClientPackingOpen) : depuis le 16/11/2026
    // le colisage n'est plus filtré par semaine. Une destination = client + code postal ; ses colis reçus (réceptions
    // clôturées) restent listés tant qu'ils ne sont pas sur une palette client livrée.
    // Le champ « week » des réponses vaut '' pour une destination (plus de semaine) ; pour une palette, c'est sa semaine
    // de création (celle de son code PALC-…-AAAA-Sss-NN), reprise sur l'étiquette.

    /** Clé "client — code postal" → [nom client, code postal] (inverse de Reception::destinationKey). */
    private function splitDestination(string $dest): ?array
    {
        $pos = mb_strrpos($dest, ' — ');
        if ($pos === false) return null;
        $client = mb_substr($dest, 0, $pos);
        $cp = mb_substr($dest, $pos + 3);
        if ($client === '') return null;
        return [$client, $cp === 'sans CP' ? '' : $cp];
    }

    private function clientPalettePayload(ClientPalette $p): array
    {
        return [
            'delivered' => $p->isDelivered(),
            'delivered_at' => $p->delivered_at,
            'delivered_by' => $p->deliveredByName,
            'id' => $p->id,
            'code' => $p->code,
            'number' => $p->number,
            'client_name' => $p->client_name,
            'postal_code' => $p->postal_code,
            'dest' => $p->destinationKey(),
            'week' => sprintf('%d-W%02d', $p->ship_year, $p->ship_week),
            'status' => $p->status,
            'nb_colis' => $p->nbColis,
            'created_at' => $p->created_at,
            'created_by' => $p->createdByName,
            'closed_at' => $p->closed_at,
            'closed_by' => $p->closedByName,
        ];
    }

    private function colisLinePayload(array $l): array
    {
        return [
            'line_id' => isset($l['line_id']) ? (int)$l['line_id'] : null,
            'num' => $l['package_number'],
            'groupage' => $l['groupage_number'],
            'of' => $l['of_number'],
            'order' => $l['order_number'],
            'line' => $l['line_number'],
            'article' => $l['label'] ?: ($l['article_reference'] ?: $l['sku']),
            'qty' => $l['quantity'],
            'unit' => $l['unit'],
            'palette_tn' => $l['palette_code'],
            'pl' => $l['pl_reference'],
            'scanned_at' => $l['scanned_at'] ?? null,
            'scanned_by' => $l['scanned_by_name'] ?? null,
        ];
    }

    /**
     * GET /api/mobile/colisage : destinations ayant des colis reçus non livrés, ou une palette client non livrée.
     * Triées par client puis code postal (comme l'écran web « Colisage client »).
     */
    public function colisageList(Request $request): Response
    {
        $user = $this->requireUser($request, 'reception_scan', 'reception_view');
        if ($user instanceof Response) return $user;

        $open = Reception::getClientPackingOpen();
        $dests = [];
        foreach ($open['clients'] as $dest => $lines) {
            $dests[$dest] = [$lines[0]['client_name'], $lines[0]['postal_code'], $lines];
        }
        // Palettes client non livrées dont la destination n'a plus de colis à livrer (palette vide, réception rouverte…).
        try {
            $rows = getPDO()->query("SELECT DISTINCT client_name, postal_code FROM client_palettes WHERE delivered_at IS NULL")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $dest = Reception::destinationKey($r['client_name'], (string)$r['postal_code']);
                $dests[$dest] ??= [$r['client_name'], (string)$r['postal_code'], []];
            }
        } catch (PDOException $e) {
            error_log("MobileApi::colisageList palettes: " . $e->getMessage());
        }
        ksort($dests, SORT_NATURAL | SORT_FLAG_CASE);   // même tri que l'écran web

        $destinations = [];
        foreach ($dests as $dest => [$client, $cp, $lines]) {
            $destinations[] = [
                'week' => '',
                'dest' => $dest,
                'client_name' => $client,
                'postal_code' => $cp,
                'total' => count($lines),
                'placed' => count(array_filter($lines, fn($l) => $l['cp_id'] !== null)),
                'delivered' => 0,   // les colis livrés ne sont plus listés
                'palettes' => array_map([$this, 'clientPalettePayload'], ClientPalette::getForDestination($client, $cp, 0)),
            ];
        }

        // Réceptions encore en cours : leurs colis apparaîtront à la clôture.
        $inProgress = [];
        foreach (Reception::getEligiblePackingLists([]) as $pl) {
            if (($pl['reception_status'] ?? null) === 'in_progress') {
                $inProgress[] = ['reference' => $pl['reference'], 'site' => $pl['site_code'], 'ship_date' => $pl['ship_date']];
            }
        }

        return $this->out(['destinations' => $destinations, 'receptions_in_progress' => $inProgress]);
    }

    /** GET /api/mobile/colisage/destination?client=… : palettes client et colis restant à placer (?week= ignoré). */
    public function colisageDestination(Request $request): Response
    {
        $user = $this->requireUser($request, 'reception_scan', 'reception_view');
        if ($user instanceof Response) return $user;

        $dest = trim((string)$request->get('client', ''));
        $destination = $this->splitDestination($dest);
        if (!$destination) return $this->error('Client manquant.', 400);
        return $this->out($this->destinationPayload($destination[0], $destination[1]));
    }

    /** Avancement d'une destination : mêmes règles que ClientPaletteController::clientProgress. */
    private function destinationPayload(string $client, string $cp): array
    {
        $dest = Reception::destinationKey($client, $cp);
        $data = Reception::getClientPackingOpen(['client' => $client, 'postal_code' => $cp]);
        $lines = $data['clients'][$dest] ?? [];
        $remaining = array_values(array_filter($lines, fn($l) => $l['cp_id'] === null));
        usort($remaining, fn($a, $b) => [$a['palette_code'], $a['package_number']] <=> [$b['palette_code'], $b['package_number']]);
        return [
            'dest' => $dest,
            'week' => '',
            'total' => count($lines),
            'placed' => count($lines) - count($remaining),
            'remaining' => array_map([$this, 'colisLinePayload'], $remaining),
            'palettes' => array_map([$this, 'clientPalettePayload'], ClientPalette::getForDestination($client, $cp, 0)),
        ];
    }

    /** POST /api/mobile/colisage/palettes {client} : nouvelle palette client (week ignoré). */
    public function colisageCreate(Request $request): Response
    {
        $user = $this->requireUser($request, 'reception_scan');
        if ($user instanceof Response) return $user;

        $dest = trim((string)($this->body($request)['client'] ?? ''));
        $destination = $this->splitDestination($dest);
        if (!$destination) return $this->error('Client manquant.', 400);
        [$client, $cp] = $destination;
        $open = Reception::getClientPackingOpen(['client' => $client, 'postal_code' => $cp]);
        if (empty($open['clients'][$dest])) {
            return $this->error("Aucun colis reçu non livré pour « {$dest} » : palette non créée.", 400);
        }
        $palette = ClientPalette::create($client, $cp, $user->id);
        if (!$palette) return $this->error('Impossible de créer la palette client.', 500);
        return $this->out($this->clientPaletteState($palette, "Palette {$palette->code} créée : scannez ses colis."));
    }

    /** GET /api/mobile/colisage/palettes/{id} */
    public function colisagePalette(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_scan', 'reception_view');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        return $this->out($this->clientPaletteState($palette));
    }

    private function clientPaletteState(ClientPalette $palette, ?string $message = null, array $extra = []): array
    {
        $palette = ClientPalette::findById($palette->id) ?? $palette;
        return $extra + [
            'message' => $message,
            'palette' => $this->clientPalettePayload($palette),
            'lines' => array_map([$this, 'colisLinePayload'], ClientPalette::getLines($palette->id)),
            'progress' => $this->destinationPayload($palette->client_name, $palette->postal_code),
        ];
    }

    /**
     * POST /api/mobile/colisage/palettes/{id}/scan {code}
     * status : added · duplicate · elsewhere · refused (rien n'est enregistré). Mêmes règles que ClientPaletteController::scanAjax.
     */
    public function colisageScan(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_scan');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        if ($palette->isClosed()) return $this->error('Palette clôturée : aucun scan possible.', 409, ['closed' => true]);
        $input = trim((string)($this->body($request)['code'] ?? ''));
        if ($input === '') return $this->error('Scan vide.', 400);

        $parsed = Colis::parseQrPayload($input);
        $packageNumber = trim((string)($parsed['package_number'] ?? '')) ?: $input;

        // Colis non livrés portant ce numéro (ou enfants du groupage portant ce numéro), toutes destinations.
        $found = Reception::getClientPackingOpen(['package' => $packageNumber]);
        $dest = $palette->destinationKey();
        $line = null;
        $otherLine = null;
        $groupageChildren = [];
        foreach ($found['clients'] as $key => $lines) {
            foreach ($lines as $l) {
                if (strcasecmp($l['package_number'], $packageNumber) === 0) {
                    if ($key === $dest) { $line = $l; } else { $otherLine = $l; }
                }
                if ($key === $dest && $l['groupage_number'] !== null && strcasecmp($l['groupage_number'], $packageNumber) === 0) {
                    $groupageChildren[] = $l['package_number'];
                }
            }
        }

        if (!$line) {
            $otherCp = $otherLine !== null && $otherLine['postal_code'] !== '' ? $otherLine['postal_code'] : 'sans CP';
            $placement = $otherLine === null && !$groupageChildren ? ClientPalette::findPlacementOfPackage($packageNumber) : null;
            if ($otherLine !== null && $otherLine['client_name'] === $palette->client_name) {
                $error = "Colis « {$packageNumber} » : même client mais autre adresse (code postal {$otherCp}). "
                       . "Il va sur une palette « " . Reception::destinationKey($otherLine['client_name'], $otherLine['postal_code']) . " ».";
            } elseif ($otherLine !== null) {
                $error = "Colis « {$packageNumber} » destiné au client « {$otherLine['client_name']} » (code postal {$otherCp}) : ne pas le mettre sur cette palette.";
            } elseif ($groupageChildren) {
                $error = "« {$packageNumber} » est un groupage : scannez ses colis un par un (" . implode(', ', $groupageChildren) . ").";
            } elseif ($placement !== null && $placement['delivered_at'] !== null) {
                $error = "Colis « {$packageNumber} » déjà livré (palette client {$placement['code']}).";
            } elseif (PackingList::findByReference($input)) {
                $error = "« {$input} » est la référence d'une Packing List : scannez des colis.";
            } elseif (Palette::findByCode($input) || preg_match('/^PA?L-/i', $input)) {
                $error = "« {$input} » est une palette Tunisie : scannez les colis un par un.";
            } elseif (preg_match('/^PALC-/i', $input)) {
                $error = "« {$input} » est une palette client : scannez des colis.";
            } else {
                $error = "Colis « {$packageNumber} » non reçu pour {$dest} (inconnu, réception non clôturée ou colis manquant).";
            }
            return $this->out($this->clientPaletteState($palette, $error . " Rien n'a été enregistré.", ['status' => 'refused', 'code' => $packageNumber]));
        }

        $add = ClientPalette::addColis($palette, (int)$line['colis_id'], $user->id);
        $origin = "palette Tunisie {$line['palette_code']} · {$line['pl_reference']}";
        $pn = $line['package_number'];
        return match ($add['status']) {
            'added' => $this->out($this->clientPaletteState($palette, "Colis {$pn} posé ({$origin}).", ['status' => 'added', 'code' => $pn])),
            'duplicate' => $this->out($this->clientPaletteState($palette, "Colis {$pn} déjà sur cette palette.", ['status' => 'duplicate', 'code' => $pn])),
            'elsewhere' => $this->out($this->clientPaletteState($palette, "Colis {$pn} déjà posé sur la palette client {$add['other_code']}. Rien n'a été enregistré.",
                ['status' => 'elsewhere', 'code' => $pn, 'other_code' => $add['other_code']])),
            default => $this->error("Erreur lors de l'enregistrement du colis.", 500),
        };
    }

    /** POST /api/mobile/colisage/palettes/{id}/remove/{lineId} */
    public function colisageRemove(Request $request, int $id, int $lineId): Response
    {
        $user = $this->requireUser($request, 'reception_scan');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        if ($palette->isClosed()) return $this->error('Palette clôturée : rouvrez-la pour retirer un colis.', 409);
        if (!ClientPalette::removeLine($id, $lineId)) return $this->error('Colis introuvable sur cette palette.', 404);
        return $this->out($this->clientPaletteState($palette, 'Colis retiré de la palette.'));
    }

    /** POST /api/mobile/colisage/palettes/{id}/close */
    public function colisageClose(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_close');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        if ($palette->nbColis === 0) return $this->error('Palette vide : scannez au moins un colis avant de la clôturer.', 400);
        if (!ClientPalette::setStatus($id, 'closed', $user->id)) return $this->error('Impossible de clôturer la palette (déjà clôturée ?).', 409);
        return $this->out($this->clientPaletteState($palette, "Palette {$palette->code} clôturée ({$palette->nbColis} colis) : imprimez son étiquette."));
    }

    /** POST /api/mobile/colisage/palettes/{id}/reopen */
    public function colisageReopen(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_close');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        if ($palette->isDelivered()) return $this->error("Palette {$palette->code} livrée : annulez d'abord la livraison (poste web) pour la rouvrir.", 409);
        if (!ClientPalette::setStatus($id, 'open', $user->id)) return $this->error('Impossible de rouvrir la palette.', 409);
        return $this->out($this->clientPaletteState($palette, "Palette {$palette->code} rouverte."));
    }

    /** POST /api/mobile/colisage/palettes/{id}/deliver : palette clôturée marquée livrée, ses colis sortent du colisage. */
    public function colisageDeliver(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_close');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        if ($palette->isDelivered()) return $this->error("Palette {$palette->code} déjà livrée.", 409);
        if (!$palette->isClosed()) return $this->error('Clôturez la palette avant de la marquer livrée.', 409);
        if (!ClientPalette::setDelivered($id, true, $user->id)) {
            return $this->error('Impossible de marquer la palette livrée (déjà livrée ou rouverte ?).', 409);
        }
        return $this->out($this->clientPaletteState($palette, "Palette {$palette->code} marquée livrée ({$palette->nbColis} colis)."));
    }

    /** POST /api/mobile/colisage/palettes/{id}/delete : palette ouverte et vide uniquement. */
    public function colisageDelete(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'reception_scan');
        if ($user instanceof Response) return $user;
        $palette = ClientPalette::findById($id);
        if (!$palette) return $this->error('Palette client non trouvée.', 404);
        if (!ClientPalette::deleteIfEmpty($id)) return $this->error('Seule une palette ouverte et vide peut être supprimée.', 409);
        return $this->out(['message' => "Palette {$palette->code} supprimée.", 'deleted' => true]
            + $this->destinationPayload($palette->client_name, $palette->postal_code));
    }

    // ------------------------------------------------------------------ Scan palettes (préparation des PL)
    // Mêmes règles que la page web « Scan colis » (ColisController::processScanAjax / processPaletteScanAjax,
    // PaletteController::processOpening / closePalette). Sans session : le groupage en cours (colis parent)
    // est tenu par l'application, qui renvoie parent_id à chaque scan.

    /** Palette d'une PL accessible à l'utilisateur, ou réponse d'erreur. */
    private function packingPalette(Palette|null $palette): Palette|Response
    {
        if (!$palette) return $this->error('Palette non trouvée.', 404);
        if ($this->user && !$palette->isAccessibleBy($this->user)) return $this->error('Palette hors de votre périmètre.', 403);
        return $palette;
    }

    private function packingColisPayload(Colis $c): array
    {
        return [
            'id' => $c->id,
            'num' => $c->package_number,
            'type' => $c->type,
            'parent' => $c->parent_package_number,
            'of' => $c->of_number,
            'client' => $c->client_name,
            'article' => $c->article_reference ?: $c->sku,
            'qty' => $c->quantity,
            'unit' => $c->unit,
            'scanned_at' => $c->scan_date_time,
        ];
    }

    /** État complet d'une palette pour l'application (palette, PL, colis, groupage en cours). */
    private function packingState(Palette $palette, ?string $message = null, array $extra = []): array
    {
        $palette = Palette::findById($palette->id) ?? $palette;
        $pl = PackingList::findById($palette->packing_list_id);
        $names = [];
        $nameOf = function (?int $uid) use (&$names): ?string {
            if (!$uid) return null;
            if (!array_key_exists($uid, $names)) {
                $u = User::findById($uid);
                $names[$uid] = $u ? (trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: $u->username) : null;
            }
            return $names[$uid];
        };
        $colis = Colis::findByPaletteId($palette->id, 'c.scan_date_time DESC, c.id DESC');
        $state = [
            'palette' => [
                'id' => $palette->id,
                'code' => $palette->code,
                'status' => $palette->status,               // generated | open | closed
                'max_colis' => $palette->max_colis,
                'colis_count' => $palette->getColisCount(), // colis de 1er niveau (comme la capacité web)
                'opened_at' => $palette->open_date_time,
                'opened_by' => $nameOf($palette->opened_by_user_id),
                'closed_at' => $palette->close_date_time,
                'closed_by' => $nameOf($palette->closed_by_user_id),
            ],
            'pl' => $pl ? ['id' => $pl->id, 'reference' => $pl->reference, 'status' => $pl->status, 'ship_date' => $pl->ship_date] : null,
            'colis' => array_map(fn(Colis $c) => $this->packingColisPayload($c), $colis),
        ];
        if ($message !== null) $state['message'] = $message;
        return $state + $extra;
    }

    /** GET /api/mobile/packing/palette?code=… : palette scannée (activation). */
    public function packingFind(Request $request): Response
    {
        $user = $this->requireUser($request, 'colis_scan');
        if ($user instanceof Response) return $user;
        $code = trim((string)$request->get('code', ''));
        if ($code === '') return $this->error('Code palette vide.', 400);
        $palette = Palette::findByCode($code);
        if (!$palette && Colis::packageNumberExists($code)) {
            return $this->error("« {$code} » est un colis : scannez d'abord le QR de la palette.", 400);
        }
        $palette = $this->packingPalette($palette);
        if ($palette instanceof Response) return $palette;
        $pl = PackingList::findById($palette->packing_list_id);
        if (!$pl || $pl->status === 'closed') {
            return $this->error("La Packing List de la palette {$palette->code} est fermée.", 400, ['state' => $this->packingState($palette)]);
        }
        return $this->out($this->packingState($palette));
    }

    /** GET /api/mobile/packing/palettes/{id} : rechargement de l'écran palette. */
    public function packingPaletteShow(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'colis_scan');
        if ($user instanceof Response) return $user;
        $palette = $this->packingPalette(Palette::findById($id));
        if ($palette instanceof Response) return $palette;
        return $this->out($this->packingState($palette));
    }

    /** POST /api/mobile/packing/palettes/{id}/open {max_colis} : ouverture d'une palette générée. */
    public function packingOpen(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'palette_open');
        if ($user instanceof Response) return $user;
        $palette = $this->packingPalette(Palette::findById($id));
        if ($palette instanceof Response) return $palette;
        if ($palette->status !== 'generated') return $this->error("La palette {$palette->code} est déjà ouverte ou fermée.", 409, ['state' => $this->packingState($palette)]);
        $pl = PackingList::findById($palette->packing_list_id);
        if (!$pl || $pl->status !== 'open') return $this->error('La Packing List doit être ouverte pour ouvrir cette palette.', 400);
        $max = (int)($this->body($request)['max_colis'] ?? 0);
        if ($max <= 0 || $max > 10000) return $this->error('Le nombre maximal de colis doit être un entier positif.', 400);
        if (!Palette::open($palette->id, $max, $user->id)) return $this->error("Erreur lors de l'ouverture de la palette.", 500);
        return $this->out($this->packingState($palette, "Palette {$palette->code} ouverte : {$max} colis au maximum."));
    }

    /**
     * POST /api/mobile/packing/palettes/{id}/scan {code, parent_id?}
     * status : added (colis posé), parent (groupage commencé), group_end (groupage terminé),
     * group_resume (reprise d'un groupage de cette palette). Refus : 409 doublon, 400 autres.
     */
    public function packingScan(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'colis_scan');
        if ($user instanceof Response) return $user;
        $palette = $this->packingPalette(Palette::findById($id));
        if ($palette instanceof Response) return $palette;
        if ($palette->status !== 'open') return $this->error("La palette {$palette->code} n'est pas ouverte : aucun scan possible.", 409, ['state' => $this->packingState($palette)]);
        $pl = PackingList::findById($palette->packing_list_id);
        if (!$pl || $pl->status === 'closed') return $this->error('La Packing List est fermée : aucun scan possible.', 400);

        $body = $this->body($request);
        $payload = trim((string)($body['code'] ?? ''));
        if ($payload === '') return $this->error('Scan vide.', 400);
        if (Palette::findByCode($payload)) return $this->error("« {$payload} » est une palette : scannez les colis.", 400);

        $parsed = Colis::parseQrPayload($payload);
        $number = $parsed['package_number'] ?? '';
        if (!$parsed || $number === '') return $this->error("Étiquette de colis non reconnue : « " . mb_substr($payload, 0, 60) . " ».", 400);

        // Groupage en cours (tenu par l'application) : le parent doit être un colis parent de cette palette.
        $parent = null;
        if (!empty($body['parent_id'])) {
            $parent = Colis::findById((int)$body['parent_id']);
            if (!$parent || $parent->type !== 'parent' || (int)$parent->palette_id !== $palette->id) $parent = null;
        }
        $isParentPayload = count($parsed) === 1;

        if ($isParentPayload) {
            // Re-scan du parent en cours : fin du groupage (comme sur le web).
            if ($parent && $parent->package_number === $number) {
                return $this->out($this->packingState($palette, "Groupage {$number} terminé.", ['status' => 'group_end', 'group' => null]));
            }
            // Parent déjà enregistré sur CETTE palette (application relancée) : reprise du groupage.
            if (!$parent && Colis::packageNumberExists($number)) {
                $existing = Colis::findOneByPackageNumberWithJoins($number);
                if ($existing && $existing->type === 'parent' && (int)$existing->palette_id === $palette->id) {
                    $n = count(Colis::findChildren($existing->id));
                    return $this->out($this->packingState($palette, "Groupage {$number} repris : scannez les colis enfants.",
                        ['status' => 'group_resume', 'group' => ['parent_id' => $existing->id, 'parent' => $number, 'children' => $n]]));
                }
            }
        }
        if (Colis::packageNumberExists($number)) {
            $where = Colis::findOneByPackageNumberWithJoins($number);
            $on = $where && $where->palette_code ? " (palette {$where->palette_code})" : '';
            return $this->error("Colis {$number} déjà scanné{$on}.", 409, ['status' => 'duplicate']);
        }
        if (!$parent && $palette->max_colis !== null && $palette->getColisCount() >= $palette->max_colis) {
            return $this->error("Capacité maximale de la palette atteinte ({$palette->max_colis} colis).", 400, ['status' => 'full']);
        }
        $json = json_encode($parsed, JSON_UNESCAPED_UNICODE);
        if ($json === false) return $this->error("Erreur d'encodage de l'étiquette.", 500);
        $now = date('Y-m-d H:i:s');

        if ($isParentPayload) {
            $new = Colis::create(['palette_id' => $palette->id, 'package_number' => $number, 'payload_json' => $json,
                'scan_date_time' => $now, 'scanned_by_user_id' => $user->id, 'type' => 'parent', 'parent_colis_id' => null]);
            if (!$new) return $this->error("Erreur lors de l'enregistrement du colis parent.", 500);
            return $this->out($this->packingState($palette, "Colis parent {$number} enregistré : scannez les colis enfants.",
                ['status' => 'parent', 'group' => ['parent_id' => $new->id, 'parent' => $number, 'children' => 0]]));
        }

        $new = Colis::create([
            'palette_id' => $parent ? null : $palette->id,
            'package_number' => $number,
            'payload_json' => $json,
            'scan_date_time' => $now,
            'scanned_by_user_id' => $user->id,
            'type' => 'product',
            'parent_colis_id' => $parent?->id,
            'client_name' => $parsed['client_name'] ?? null,
            'of_number' => $parsed['of_number'] ?? null,
            'order_number' => $parsed['order_number'] ?? null,
            'sku' => $parsed['sku'] ?? null,
            'label' => $parsed['label'] ?? null,
            'quantity' => isset($parsed['qty']) && $parsed['qty'] !== '' ? (float)$parsed['qty'] : null,
            'internal_reference' => $parsed['ref_interne'] ?? null,
            'article_reference' => $parsed['ref_article'] ?? null,
            'unit' => $parsed['unit'] ?? null,
            'postal_code' => $parsed['code_postal'] ?? null,
            'line_number' => $parsed['ligne'] ?? null,
        ]);
        if (!$new) return $this->error("Erreur lors de l'enregistrement du colis {$number}.", 500);
        $group = $parent ? ['parent_id' => $parent->id, 'parent' => $parent->package_number, 'children' => count(Colis::findChildren($parent->id))] : null;
        return $this->out($this->packingState($palette, $parent ? "Colis {$number} ajouté au groupage {$parent->package_number}." : "Colis {$number} enregistré.",
            ['status' => 'added', 'group' => $group]));
    }

    /** POST /api/mobile/packing/palettes/{id}/close : fermeture d'une palette ouverte. */
    public function packingClose(Request $request, int $id): Response
    {
        $user = $this->requireUser($request, 'palette_close');
        if ($user instanceof Response) return $user;
        $palette = $this->packingPalette(Palette::findById($id));
        if ($palette instanceof Response) return $palette;
        if ($palette->status !== 'open') return $this->error('La palette ne peut être fermée que si elle est ouverte.', 409, ['state' => $this->packingState($palette)]);
        if (!Palette::updateFields($palette->id, ['status' => 'closed', 'close_date_time' => date('Y-m-d H:i:s'), 'closed_by_user_id' => $user->id])) {
            return $this->error('Erreur lors de la fermeture de la palette.', 500);
        }
        return $this->out($this->packingState($palette, "Palette {$palette->code} fermée."));
    }

    // ------------------------------------------------------------------ traitement des scans

    private function handlePalette(Reception $reception, string $code, ?string $at): array
    {
        if ($code === '') return ['status' => 'error', 'message' => 'Scan vide.'];

        $palette = Palette::findByCode($code);
        if ($palette) {
            // Palette contrôlée colis par colis sur la tablette (colis déjà marqués reçus dans cette réception) :
            // reçue en vérification, ses colis non scannés restent manquants. Sinon : palette déclarée complète.
            $complete = !$this->hasCheckedColis($reception, $palette);
            $scan = Reception::scanPalette($reception, $palette, $this->user?->id, $complete);
            $status = $scan['status'] === 'completed' ? 'received' : $scan['status'];
            $origin = null;
            if ($status === 'unexpected') {
                $origin = PackingList::findById($palette->packing_list_id)?->reference;
            }
            $messages = [
                'received'   => "Palette {$palette->code} reçue.",
                'duplicate'  => "Palette {$palette->code} déjà reçue" . (!empty($scan['other_pl_reference']) ? " (réception de {$scan['other_pl_reference']})" : '') . '.',
                'unexpected' => "Palette {$palette->code} n'appartient pas à cette Packing List" . ($origin ? " (elle est sur {$origin})" : '') . " : enregistrée comme inattendue.",
            ];
            return ['status' => $status, 'code' => $palette->code, 'message' => $messages[$status] ?? "Palette {$palette->code} : {$status}.", 'origin_pl' => $origin];
        }

        if (PackingList::findByReference($code)) {
            return ['status' => 'error', 'message' => "« {$code} » est la référence d'une Packing List : scannez une palette. Rien n'a été enregistré."];
        }
        if (preg_match('/^PA?L-/i', $code)) {
            return ['status' => 'error', 'message' => "Palette « {$code} » introuvable : vérifiez le code. Rien n'a été enregistré."];
        }
        $packageNumber = $this->packageNumberOf($code);
        $colis = $this->findColisWithPalette($packageNumber);
        return ['status' => 'error', 'message' => $colis
            ? "« {$packageNumber} » est un colis : scannez l'étiquette de la palette {$colis['palette_code']}. Rien n'a été enregistré."
            : "Code « {$code} » inconnu : scannez l'étiquette d'une palette. Rien n'a été enregistré."];
    }

    /** Étiquette complète (QR) ou simple numéro de colis (saisie, code-barres). */
    private function packageNumberOf(string $input): string
    {
        $parsed = (str_contains($input, ';') || str_contains($input, '|')) ? Colis::parseQrPayload($input) : [];
        return trim((string)($parsed['package_number'] ?? '')) ?: trim($input);
    }

    /** Colis par numéro avec sa palette Tunisie (celle de son groupage pour un enfant), null si inconnu. */
    private function findColisWithPalette(string $packageNumber): ?array
    {
        $stmt = getPDO()->prepare("SELECT c.id, c.package_number, c.parent_colis_id, c.reception_id,
                                          p.id AS palette_id, p.code AS palette_code, p.reception_id AS palette_reception_id
                                   FROM colis c LEFT JOIN colis par ON par.id = c.parent_colis_id
                                   JOIN palettes p ON p.id = COALESCE(c.palette_id, par.palette_id)
                                   WHERE c.package_number = :pn LIMIT 1");
        $stmt->execute([':pn' => $packageNumber]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Des colis de cette palette ont-ils été contrôlés (marqués reçus) dans cette réception ? */
    private function hasCheckedColis(Reception $reception, Palette $palette): bool
    {
        $stmt = getPDO()->prepare("SELECT 1 FROM colis c LEFT JOIN colis par ON par.id = c.parent_colis_id
                                   WHERE COALESCE(c.palette_id, par.palette_id) = :pid AND c.reception_id = :rid LIMIT 1");
        $stmt->execute([':pid' => $palette->id, ':rid' => $reception->id]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Contrôle colis par colis (application tablette) : palette déjà reçue dans cette réception, ou palette attendue
     * en cours de contrôle avant sa validation (« Terminer » envoie ensuite la palette, reçue en vérification).
     * Le colis est marqué reçu tout de suite (colis.reception_id) ; groupage scanné = lui et ses enfants,
     * enfant scanné = lui et son groupage (mêmes règles que Reception::scanColis).
     * @return array ['status' => checked|duplicate|other_palette|unknown|palette_not_received, 'package_number', 'palette_code']
     */
    private function scanColisControl(Reception $reception, Palette $palette, string $input, ?string $at): array
    {
        $packageNumber = $this->packageNumberOf($input);
        $out = ['package_number' => $packageNumber, 'palette_code' => null];

        $stmt = getPDO()->prepare("SELECT reception_id FROM palettes WHERE id = :id");
        $stmt->execute([':id' => $palette->id]);
        $palRid = $stmt->fetchColumn();
        $palRid = ($palRid === false || $palRid === null) ? null : (int)$palRid;
        $paletteOk = $palRid === $reception->id
            || ($palRid === null && $palette->packing_list_id === $reception->packing_list_id && $palette->status === 'closed');
        if (!$paletteOk) return ['status' => 'palette_not_received'] + $out;

        $colis = $this->findColisWithPalette($packageNumber);
        if (!$colis) return ['status' => 'unknown'] + $out;
        $out = ['package_number' => $colis['package_number'], 'palette_code' => $colis['palette_code']];
        if ((int)$colis['palette_id'] !== $palette->id) return ['status' => 'other_palette'] + $out;
        if ($colis['reception_id'] !== null) return ['status' => 'duplicate'] + $out;

        $userId = $this->user?->id;
        $stmt = getPDO()->prepare("UPDATE colis SET reception_id = :rid, received_at = COALESCE(:at, NOW()), received_by_user_id = :uid
                                   WHERE (id = :id1 OR parent_colis_id = :id2 OR id = :parent) AND reception_id IS NULL");
        $stmt->bindValue(':rid', $reception->id, PDO::PARAM_INT);
        $stmt->bindValue(':at', $at, $at === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':uid', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':id1', (int)$colis['id'], PDO::PARAM_INT);
        $stmt->bindValue(':id2', (int)$colis['id'], PDO::PARAM_INT);
        $stmt->bindValue(':parent', $colis['parent_colis_id'] !== null ? (int)$colis['parent_colis_id'] : 0, PDO::PARAM_INT);
        $stmt->execute();
        return ['status' => $stmt->rowCount() > 0 ? 'checked' : 'duplicate'] + $out;
    }

    private function handleColis(Reception $reception, string $code, string $paletteCode, ?string $at): array
    {
        if ($code === '') return ['status' => 'error', 'message' => 'Scan vide.'];
        $palette = $paletteCode !== '' ? Palette::findByCode($paletteCode) : null;
        if (!$palette) return ['status' => 'error', 'message' => "Palette « {$paletteCode} » introuvable."];

        $r = $this->scanColisControl($reception, $palette, $code, $at);
        $pn = $r['package_number'];
        return match ($r['status']) {
            'checked' => ['status' => 'checked', 'code' => $pn, 'message' => "{$pn} vérifié."],
            'duplicate' => ['status' => 'duplicate', 'code' => $pn, 'message' => "{$pn} déjà vérifié."],
            'other_palette' => ['status' => 'other_palette', 'code' => $pn, 'palette_code' => $r['palette_code'],
                'message' => "{$pn} est sur {$r['palette_code']} : pas dans cette palette. Rien n'a été enregistré."],
            'palette_not_received' => ['status' => 'error', 'code' => $pn,
                'message' => "La palette {$palette->code} n'est pas une palette attendue de cette réception : scannez-la d'abord. Rien n'a été enregistré."],
            default => ['status' => 'unknown', 'code' => $pn, 'message' => "Colis « {$pn} » inconnu. Rien n'a été enregistré."],
        };
    }

    // ------------------------------------------------------------------ état renvoyé à la tablette

    private function statePayload(Reception $reception): array
    {
        $pl = PackingList::findById($reception->packing_list_id);
        $site = $pl && $pl->site_id ? Site::findById($pl->site_id) : null;
        $state = Reception::getState($reception);

        // Numéros de colis enfants (groupages) → colis de premier niveau, pour le contrôle hors réseau.
        $children = [];
        try {
            $stmt = getPDO()->prepare("SELECT ch.package_number AS child, par.package_number AS parent
                                       FROM colis ch JOIN colis par ON par.id = ch.parent_colis_id
                                       JOIN palettes p ON p.id = par.palette_id
                                       WHERE p.packing_list_id = :pl AND p.status = 'closed'");
            $stmt->execute([':pl' => $reception->packing_list_id]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $children[$row['parent']][] = $row['child'];
        } catch (PDOException $e) {
            error_log("MobileApi::statePayload enfants R{$reception->id}: " . $e->getMessage());
        }

        $palettes = array_map(fn(array $p) => [
            'code' => $p['code'],
            'received' => $p['received'],
            'scanned_at' => $p['scanned_at'],
            'nb_colis' => $p['nb_colis'],
            'nb_checked' => $p['nb_received'],
            'mode' => $p['mode'],   // none · global (complète) · detailed (vérifiée, colis manquants)
            'colis' => array_map(fn(array $c) => [
                'num' => $c['package_number'],
                'type' => $c['type'],
                'of' => $c['of_number'],
                'article' => $c['label'] ?: ($c['article_reference'] ?: $c['sku']),
                'qty' => $c['quantity'] !== null ? (float)$c['quantity'] : null,
                'checked' => $c['received'],
                'children' => $children[$c['package_number']] ?? [],
            ], $p['colis']),
        ], $state['palettes']);

        return [
            'reception' => [
                'id' => $reception->id,
                'status' => $reception->status,
                'started_at' => $reception->started_at,
                'started_by' => $reception->startedByName,
                'closed_at' => $reception->closed_at,
                'closed_by' => $reception->closedByName,
                'discrepancy_count' => $reception->discrepancy_count,
                'comment' => $reception->comment,
                'pl_id' => $reception->packing_list_id,
                'pl_reference' => $pl?->reference,
                'ship_date' => $pl?->ship_date,
                'site' => $site?->code,
            ],
            'palettes' => $palettes,
            'unexpected' => array_map(fn(array $u) => [
                'code' => $u['code'], 'origin_pl' => $u['origin_pl_reference'], 'scanned_at' => $u['scanned_at'],
            ], $state['unexpected_palettes']),
            'counts' => $state['counts'],
            'missing_palettes' => array_map(fn(array $m) => ['code' => $m['code'], 'nb_colis' => $m['nb_colis']], $state['missing_palettes']),
            'missing_colis' => array_map(fn(array $list) => array_column($list, 'package_number'), $state['missing_colis']),
            'discrepancy_count' => $state['discrepancy_count'],
            'server_time' => date('Y-m-d H:i:s'),
        ];
    }

    // ------------------------------------------------------------------ anti-force brute (table login_attempts existante)

    private function countFailedAttempts(string $username, string $ip): int
    {
        try {
            $stmt = getPDO()->prepare("SELECT COUNT(*) FROM login_attempts WHERE username = :u AND ip_address = :ip
                                       AND attempted_at >= (NOW() - INTERVAL :win MINUTE)");
            $stmt->bindValue(':u', $username);
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':win', self::LOGIN_ATTEMPTS_WINDOW_MIN, PDO::PARAM_INT);
            $stmt->execute();
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("MobileApi::countFailedAttempts - " . $e->getMessage());
            return 0;
        }
    }

    private function recordFailedAttempt(string $username, string $ip): void
    {
        try {
            getPDO()->prepare("INSERT INTO login_attempts (username, ip_address) VALUES (:u, :ip)")->execute([':u' => $username, ':ip' => $ip]);
        } catch (PDOException $e) {
            error_log("MobileApi::recordFailedAttempt - " . $e->getMessage());
        }
    }

    private function clearFailedAttempts(string $username, string $ip): void
    {
        try {
            getPDO()->prepare("DELETE FROM login_attempts WHERE username = :u AND ip_address = :ip")->execute([':u' => $username, ':ip' => $ip]);
        } catch (PDOException $e) {
            error_log("MobileApi::clearFailedAttempts - " . $e->getMessage());
        }
    }
}
