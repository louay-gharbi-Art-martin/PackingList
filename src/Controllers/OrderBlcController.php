<?php
// src/Controllers/OrderBlcController.php

namespace App\Controllers;

use App\Lib\Auth;
use App\Lib\ExportSanitizer;
use App\Lib\Request;
use App\Lib\Response;
use App\Models\ColisBlc;
use App\Models\Site;
use DateTime;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Saisie des BLC AMF : on coche des colis (d'un même client + adresse) et on leur attribue un BLC commun.
 * Chaque utilisateur ne voit que les colis des Packing Lists de son site. Permission : order_blc_manage.
 */
class OrderBlcController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
        Auth::protect();
    }

    /** Administrateur sans site de rattachement : il choisit le site sur lequel il travaille (?site=). */
    private function isGlobalAdmin(): bool
    {
        return Auth::user()->site_id === null && Auth::hasRole('Administrateur');
    }

    /** Sites proposés à un administrateur global (sites actifs). */
    private function adminSites(): array
    {
        return Site::getAllActive();
    }

    /** Valeur de workSiteId() quand l'administrateur global a choisi « Tous les sites » (?site=all). */
    private const ALL_SITES = 0;

    /**
     * Site de travail : celui du compte ; pour un administrateur global, le site demandé (paramètre « site »),
     * et par défaut (ou « all », ou un site inconnu) ALL_SITES : tous les sites. null : compte sans site et non administrateur.
     */
    private function workSiteId(Request $request): ?int
    {
        if (($own = Auth::user()->site_id) !== null) return (int)$own;
        if (!$this->isGlobalAdmin()) return null;
        $raw = (string)($request->post('site', '') ?: $request->get('site', ''));
        $ids = array_map(fn($s) => (int)$s->id, $this->adminSites());
        return in_array((int)$raw, $ids, true) ? (int)$raw : self::ALL_SITES;
    }

    /**
     * Site sur lequel enregistrer les colis cochés : le site de travail, ou en vue « Tous les sites »
     * le site commun des colis (refus s'ils sont sur plusieurs sites). Renvoie [siteId, null] ou [null, Response d'erreur].
     */
    private function siteForColis(Request $request, array $colisIds): array
    {
        $siteId = $this->workSiteId($request);
        if ($siteId === null) return [null, Response::json(['error' => 'Votre compte n\'est rattaché à aucun site.'], 403)];
        if ($siteId !== self::ALL_SITES) return [$siteId, null];
        $sites = ColisBlc::sitesOfColis($colisIds);
        if ($sites === null) return [null, Response::json(['error' => 'Erreur lors de la vérification du site des colis.'], 500)];
        if (count($sites) > 1) {
            $codes = array_map(fn($id) => Site::findById($id)?->code ?? (string)$id, $sites);
            return [null, Response::json(['error' => 'Les colis sélectionnés sont sur plusieurs sites (' . implode(', ', $codes)
                . ') : un BL Tunisie ne concerne qu\'un seul site. Sélectionnez les colis d\'un seul site.'], 400)];
        }
        return [$sites[0] ?? null, null];
    }

    /** BL Tunisie par commande (vue par défaut) : commandes → lignes → colis. */
    public function index(Request $request): Response
    {
        return $this->listing($request, 'commande');
    }

    /**
     * BL Tunisie par palette : palettes → commandes → colis ; cocher une palette sélectionne tous ses colis.
     * Permission propre order_blc_palette, en plus de order_blc_manage (vérifiée dans listing()).
     */
    public function byPalette(Request $request): Response
    {
        $this->authorize('order_blc_palette');
        return $this->listing($request, 'palette');
    }

    /** Liste des colis à saisir, regroupés selon $vue ('commande' | 'palette'). L'attribution est la même (assignAjax). */
    private function listing(Request $request, string $vue): Response
    {
        $this->authorize('order_blc_manage');
        $pageTitle = $vue === 'palette' ? 'BL Tunisie par palette' : 'BL Tunisie par commande';
        $siteId = $this->workSiteId($request);
        if ($siteId === null) {
            return $this->view('order_blc/index.php', ['pageTitle' => $pageTitle, 'site' => null, 'vue' => $vue]);
        }

        $all = $siteId === self::ALL_SITES;
        $modelSite = $all ? null : $siteId; // null : tous les sites
        $weeks = ColisBlc::getShipWeeks($modelSite);
        // Semaine en cours toujours proposée (même sans PL encore), à sa place dans l'ordre décroissant.
        $now = new DateTime();
        $currentWeek = ['year' => (int)$now->format('o'), 'week' => (int)$now->format('W'), 'nb_pl' => 0, 'nb_pal' => 0];
        $weekKey = fn(array $w) => sprintf('%d-W%02d', $w['year'], $w['week']);
        if (!in_array($weekKey($currentWeek), array_map($weekKey, $weeks), true)) {
            $weeks[] = $currentWeek;
            usort($weeks, fn($a, $b) => $weekKey($b) <=> $weekKey($a));
        }
        // Semaine d'expédition ISO (?week=2026-W42, "all" = toutes) ; par défaut la semaine en cours.
        $weekParam = (string)$request->get('week', '');
        if ($weekParam === '') {
            $weekParam = $weekKey($currentWeek);
        }
        $filters = [
            'week' => 'all',
            'q' => mb_substr(trim((string)$request->get('q', '')), 0, 100),
        ];
        if (preg_match('/^(\d{4})-W(\d{1,2})$/', $weekParam, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 53) {
            $monday = (new DateTime())->setISODate((int)$m[1], (int)$m[2]);
            $filters['week'] = sprintf('%d-W%02d', (int)$m[1], (int)$m[2]);
            $filters['date_from'] = $monday->format('Y-m-d');
            $filters['date_to'] = $monday->modify('+6 days')->format('Y-m-d');
        }

        $colis = ColisBlc::getColis($modelSite, $filters);
        return $this->view('order_blc/index.php', [
            'pageTitle' => $pageTitle,
            'vue' => $vue,
            'site' => $all ? (object)['id' => self::ALL_SITES, 'name' => 'Tous les sites', 'code' => 'tous'] : Site::findById($siteId),
            'allSites' => $all,
            'colis' => $colis,
            'filters' => $filters,
            'weeks' => $weeks,
            'nbMissing' => count(array_filter($colis, fn($c) => $c['blc_amf'] === null)),
            // Administrateur global : sélecteur de site + site propagé dans les liens et les requêtes
            'adminSites' => $this->isGlobalAdmin() ? $this->adminSites() : [],
            'siteParam' => $this->isGlobalAdmin() ? ($all ? 'all' : $siteId) : null,
        ]);
    }

    /**
     * Attribution AJAX d'un BLC commun aux colis cochés.
     * 200 attribué · 400 saisie invalide · 403 compte sans site · 409 clients mélangés / BLC d'un autre client.
     */
    public function assignAjax(Request $request): Response
    {
        $this->authorize('order_blc_manage');
        [$siteId, $err] = $this->siteForColis($request, (array)$request->post('colis_ids', []));
        if ($err) return $err;
        if ($siteId === null) return Response::json(['error' => 'Aucun colis sélectionné.'], 400);
        $blc = trim((string)$request->post('blc_amf', ''));
        if ($blc === '') {
            return Response::json(['error' => 'Saisissez un N° de BL Tunisie.'], 400);
        }
        if (!ColisBlc::isValidNumber($blc)) {
            return Response::json(['error' => "N° de BL Tunisie invalide : " . ColisBlc::MAX_LENGTH . " chiffres maximum, sans lettre ni symbole."], 400);
        }

        // Code postal de livraison confirmé (ou corrigé) dans la popup : obligatoire, un seul par BLC.
        $deliveryCp = ColisBlc::normalizePostalCode((string)$request->post('delivery_postal_code', ''));
        if ($deliveryCp === '') {
            return Response::json(['error' => 'Confirmez le code postal de livraison.', 'field' => 'cp'], 400);
        }
        if (!ColisBlc::isValidPostalCode($deliveryCp)) {
            return Response::json(['error' => "Code postal de livraison invalide : lettres, chiffres, espace ou tiret, au moins un chiffre, "
                . ColisBlc::POSTAL_MAX_LENGTH . ' caractères maximum.', 'field' => 'cp'], 400);
        }

        $result = ColisBlc::assign((array)$request->post('colis_ids', []), $blc, $deliveryCp, $siteId, Auth::id(), $request->post('add_to_existing') === '1');
        $code = match ($result['status']) { 'ok' => 200, 'invalid' => 400, 'error' => 500, default => 409 };
        if ($code === 200) {
            return Response::json(['success' => true, 'message' => $result['message']]);
        }
        // 'exists' : BLC déjà porté par d'autres colis du site → la page demande confirmation puis renvoie add_to_existing=1
        return Response::json(['error' => $result['message'], 'confirm_add' => $result['status'] === 'exists'], $code);
    }

    /** Récapitulatif d'un BLC (?blc=...) : colis, commande, quantités, PL, palettes. */
    public function detail(Request $request): Response
    {
        $this->authorize('order_blc_manage');
        $detail = $this->blcDetailOrNull($request);
        if ($detail === null) {
            return $this->redirect('/commandes-blc');
        }
        return $this->view('order_blc/detail.php', ['pageTitle' => 'BL Tunisie ' . $detail['blc'],
            'siteParam' => $this->isGlobalAdmin() ? $detail['siteId'] : null] + $detail);
    }

    public function detailXlsx(Request $request): void
    {
        $this->authorize('order_blc_manage');
        if (($detail = $this->blcDetailOrNull($request)) === null) { $this->redirect('/commandes-blc')->send(); exit; }
        ['blc' => $blc, 'lines' => $lines, 'summary' => $s] = $detail;

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr('BL Tunisie ' . preg_replace('#[\\\\/?*\[\]:]#', '_', $blc), 0, 31));
        $rows = [
            ['BL Tunisie ' . ExportSanitizer::cell($blc)],
            ['Commande', ExportSanitizer::cell(implode(', ', $s['orders']))],
            ['Client', ExportSanitizer::cell(implode(', ', $s['clients']))],
            ['Code postal de livraison', ExportSanitizer::cell(implode(', ', $s['delivery_postal_codes']) ?: 'non confirmé')],
            ['Code postal (étiquette)', ExportSanitizer::cell(implode(', ', $s['postal_codes']))],
            ['Packing List(s)', ExportSanitizer::cell(implode(', ', $s['pl_references']))],
            ['Nombre de colis', $s['nb_colis']],
            ['Quantité totale', $s['total_qty']],
            [],
            ['N° commande', 'N° ligne', 'Colis', 'Groupage', 'OF', 'Réf. interne', 'Code article', 'Libellé',
             'Référencement client', 'Quantité', 'Unité', 'Packing List', 'Palette', 'Expédiée le'],
        ];
        $headerRow = count($rows);
        foreach ($lines as $l) {
            $rows[] = [ExportSanitizer::cell($l['order_number'] ?? ''), ExportSanitizer::cell((string)($l['line_number'] ?? '')),
                       ExportSanitizer::cell($l['package_number']), ExportSanitizer::cell($l['groupage_number'] ?? ''),
                       ExportSanitizer::cell($l['of_number'] ?? ''), ExportSanitizer::cell($l['internal_reference'] ?? ''),
                       ExportSanitizer::cell($l['article_reference'] ?? ''), ExportSanitizer::cell($l['label'] ?? ''),
                       ExportSanitizer::cell($l['sku'] ?? ''), is_numeric($l['quantity']) ? (float)$l['quantity'] : '',
                       ExportSanitizer::cell($l['unit'] ?? ''), ExportSanitizer::cell($l['pl_reference']),
                       ExportSanitizer::cell($l['palette_code']), $l['ship_date'] ? (new DateTime($l['ship_date']))->format('d/m/Y') : ''];
        }
        $sheet->fromArray($rows, null, 'A1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2:A8')->getFont()->setBold(true);
        $sheet->getStyle("A{$headerRow}:N{$headerRow}")->getFont()->setBold(true);
        $sheet->setAutoFilter("A{$headerRow}:N" . ($headerRow + count($lines)));
        $sheet->freezePane('A' . ($headerRow + 1));
        foreach (range('A', 'N') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $this->blcFilename($blc) . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = new Xlsx($spreadsheet);
        if (ob_get_length()) ob_end_clean();
        $writer->save('php://output');
        exit;
    }

    public function detailPdf(Request $request): void
    {
        $this->authorize('order_blc_manage');
        if (($detail = $this->blcDetailOrNull($request)) === null) { $this->redirect('/commandes-blc')->send(); exit; }
        $logoPath = ROOT_PATH . '/logo.jpg';
        $html = $this->renderPartial('order_blc/detail_pdf.php', $detail + [
            'site' => Site::findById($detail['siteId']),
            'appName' => APP_NAME,
            'currentDate' => (new DateTime())->format('d/m/Y H:i'),
            'logoBase64' => is_readable($logoPath) ? base64_encode(file_get_contents($logoPath)) : null,
        ]);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->getCanvas()->page_text(780, 570, "{PAGE_NUM} / {PAGE_COUNT}", null, 7, [0.4, 0.4, 0.4]);

        if (ob_get_level()) ob_end_clean();
        $dompdf->stream($this->blcFilename($detail['blc']) . '.pdf', ['Attachment' => true]);
        exit;
    }

    /**
     * BLC demandé (?blc=) limité au site de l'utilisateur ; en vue « Tous les sites », le site du BL lui-même.
     * Flash + null si introuvable. Le détail renvoyé porte 'siteId' : le site réel du BL.
     */
    private function blcDetailOrNull(Request $request): ?array
    {
        $blc = trim((string)$request->get('blc', ''));
        $siteId = $this->workSiteId($request);
        if ($siteId === self::ALL_SITES) {
            $siteId = $blc !== '' ? ColisBlc::siteOfBl($blc) : null;
            if ($siteId === null) {
                $this->flash(FLASH_ERROR, "BL Tunisie « {$blc} » introuvable.");
                return null;
            }
        }
        $detail = ($blc !== '' && $siteId !== null) ? ColisBlc::getBlcDetail($blc, $siteId) : null;
        if ($detail === null) {
            $this->flash(FLASH_ERROR, $siteId === null ? 'Votre compte n\'est rattaché à aucun site.' : "BL Tunisie « {$blc} » introuvable sur votre site.");
            return null;
        }
        return $detail + ['siteId' => $siteId];
    }

    private function blcFilename(string $blc): string
    {
        return 'BL_Tunisie_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $blc) . '_' . date('Ymd_His');
    }

    /** Retrait AJAX du BLC des colis cochés. */
    public function removeAjax(Request $request): Response
    {
        $this->authorize('order_blc_manage');
        if (($siteId = $this->workSiteId($request)) === null) {
            return Response::json(['error' => 'Votre compte n\'est rattaché à aucun site.'], 403);
        }
        $result = ColisBlc::remove((array)$request->post('colis_ids', []), $siteId === self::ALL_SITES ? null : $siteId);
        if ($result === false) {
            return Response::json(['error' => 'Erreur lors du retrait du BL Tunisie.'], 500);
        }
        if ($result['removed'] === 0 && $result['locked'] > 0) {
            return Response::json(['error' => "Ces {$result['locked']} colis sont déjà dans un pré-BL AMF : leur BL Tunisie ne peut pas être retiré. Retirez d'abord le pré-BL AMF."], 409);
        }
        return Response::json(['success' => true, 'removed_ids' => $result['removed_ids'],
            'message' => "BL Tunisie retiré de {$result['removed']} colis."
                . ($result['locked'] ? " {$result['locked']} colis déjà dans un pré-BL AMF n'ont pas été modifiés." : '')]);
    }
}
