<?php
// src/Controllers/PreBlAmfController.php

namespace App\Controllers;

use App\Lib\Auth;
use App\Lib\Request;
use App\Lib\Response;
use App\Models\ColisBlc;
use App\Models\PreBlAmf;
use App\Models\Site;

/**
 * Pré-BL AMF : liste des BL Tunisie ; on en coche un ou plusieurs et on leur attribue un pré-BL AMF.
 * Accès : permission order_blc_manage (la même que l'écran BL Tunisie).
 * Comme le BL Tunisie : un compte rattaché à un site ne voit et ne modifie que les BL Tunisie de son site ;
 * seul l'administrateur sans site voit tous les sites.
 */
class PreBlAmfController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
        Auth::protect();
    }

    /** Site du compte (null = administrateur sans site, qui voit tous les sites). */
    private function ownSiteId(): ?int
    {
        $site = Auth::user()->site_id;
        return $site === null ? null : (int)$site;
    }

    /** Permission order_blc_manage ; un compte sans site doit être administrateur. */
    private function deny(Request $request): ?Response
    {
        $ok = Auth::can('order_blc_manage') && ($this->ownSiteId() !== null || Auth::hasRole('Administrateur'));
        if ($ok) return null;
        if ($request->server('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest') {
            return Response::json(['error' => 'Accès non autorisé : permission order_blc_manage et site de rattachement nécessaires.'], 403);
        }
        if (!Auth::can('order_blc_manage')) {
            $this->authorize('order_blc_manage');
            return null;
        }
        $this->flash(FLASH_ERROR, 'Votre compte n\'est rattaché à aucun site : écran Pré-BL AMF indisponible.');
        return $this->redirect('/');
    }

    /** 403 si un des BL Tunisie demandés n'est pas (entièrement) du site du compte. */
    private function denyOtherSite(array $bls): ?Response
    {
        $site = $this->ownSiteId();
        if ($site === null) return null;
        $outside = PreBlAmf::blsOutsideSite($bls, $site);
        if ($outside === null) return Response::json(['error' => 'Erreur lors de la vérification du site des BL Tunisie.'], 500);
        if (!$outside) return null;
        return Response::json(['error' => 'BL Tunisie hors de votre site : ' . implode(', ', $outside) . '.'], 403);
    }

    public function index(Request $request): Response
    {
        if ($r = $this->deny($request)) return $r;
        $status = (string)$request->get('status', 'missing');
        $filters = [
            'status' => in_array($status, ['missing', 'filled', ''], true) ? $status : 'missing',
            'q' => mb_substr(trim((string)$request->get('q', '')), 0, 100),
            // Compte rattaché à un site : toujours son site, quel que soit ?site=.
            'site_id' => $this->ownSiteId() ?? ((int)$request->get('site', 0) ?: null),
            'week' => '',
        ];
        // Semaine d'expédition ISO (?week=2026-W48) ; vide = toutes les semaines.
        if (preg_match('/^(\d{4})-W(\d{1,2})$/', (string)$request->get('week', ''), $m) && (int)$m[2] >= 1 && (int)$m[2] <= 53) {
            $monday = (new \DateTime())->setISODate((int)$m[1], (int)$m[2]);
            $filters['week'] = sprintf('%d-W%02d', (int)$m[1], (int)$m[2]);
            $filters['date_from'] = $monday->format('Y-m-d');
            $filters['date_to'] = $monday->modify('+6 days')->format('Y-m-d');
        }
        $bls = PreBlAmf::getBlTunisie($filters);
        return $this->view('pre_bl_amf/index.php', [
            'pageTitle' => 'Pré-BL AMF',
            'bls' => $bls,
            // Contenu de chaque BL (colis), affiché à l'ouverture de la ligne
            'colisByBl' => PreBlAmf::getColisByBl(array_column($bls, 'bl_tunisie'), $this->ownSiteId()),
            'filters' => $filters,
            'sites' => Site::getAllActiveProduction(),
            'weeks' => PreBlAmf::getShipWeeks($filters['site_id']),
            'isAdmin' => Auth::user()->site_id === null,
        ]);
    }

    /** Attribution AJAX : 200 attribué · 400 saisie invalide · 409 N° déjà utilisé (confirmation possible). */
    public function assignAjax(Request $request): Response
    {
        if ($r = $this->deny($request)) return $r;
        $preBl = trim((string)$request->post('pre_bl_amf', ''));
        if ($preBl === '') return Response::json(['error' => 'Saisissez un N° de pré-BL AMF.'], 400);
        if (!ColisBlc::isValidNumber($preBl)) {
            return Response::json(['error' => 'N° de pré-BL AMF invalide : ' . ColisBlc::MAX_LENGTH . ' chiffres maximum, sans lettre ni symbole.'], 400);
        }
        $bls = (array)$request->post('bl_tunisie', []);
        if ($r = $this->denyOtherSite($bls)) return $r;
        $result = PreBlAmf::assign($bls, $preBl, Auth::id(), $request->post('add_to_existing') === '1');
        $code = match ($result['status']) { 'ok' => 200, 'invalid' => 400, 'error' => 500, default => 409 };
        if ($code === 200) return Response::json(['success' => true, 'message' => $result['message']]);
        return Response::json(['error' => $result['message'], 'confirm_add' => $result['status'] === 'exists'], $code);
    }

    public function removeAjax(Request $request): Response
    {
        if ($r = $this->deny($request)) return $r;
        $bls = (array)$request->post('bl_tunisie', []);
        if ($r = $this->denyOtherSite($bls)) return $r;
        $n = PreBlAmf::remove($bls);
        if ($n === false) return Response::json(['error' => 'Erreur lors du retrait du pré-BL AMF.'], 500);
        return Response::json(['success' => true, 'message' => "Pré-BL AMF retiré ({$n} colis)."]);
    }
}
