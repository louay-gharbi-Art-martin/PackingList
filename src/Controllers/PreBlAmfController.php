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
 * Pré-BL AMF : liste des BL Tunisie de tous les sites ; on en coche un ou plusieurs et on leur attribue un pré-BL AMF.
 * Accès : permission order_blc_manage, et compte du site AMF (site de type réception) ou administrateur sans site.
 */
class PreBlAmfController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
        Auth::protect();
    }

    /** Compte autorisé : administrateur sans site, ou compte rattaché à un site de réception (AMF). */
    private function allowed(): bool
    {
        $user = Auth::user();
        if ($user->site_id === null) return Auth::hasRole('Administrateur');
        $site = Site::findById((int)$user->site_id);
        return $site !== null && $site->type === 'reception';
    }

    private function deny(Request $request): ?Response
    {
        $this->authorize('order_blc_manage');
        if ($this->allowed()) return null;
        if ($request->server('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest') return Response::json(['error' => 'Écran réservé au site AMF et aux administrateurs.'], 403);
        $this->flash(FLASH_ERROR, 'L\'écran Pré-BL AMF est réservé au site AMF et aux administrateurs.');
        return $this->redirect('/');
    }

    public function index(Request $request): Response
    {
        if ($r = $this->deny($request)) return $r;
        $status = (string)$request->get('status', 'missing');
        $filters = [
            'status' => in_array($status, ['missing', 'filled', ''], true) ? $status : 'missing',
            'q' => mb_substr(trim((string)$request->get('q', '')), 0, 100),
            'site_id' => (int)$request->get('site', 0) ?: null,
            'week' => '',
        ];
        // Semaine d'expédition ISO (?week=2026-W48) ; vide = toutes les semaines.
        if (preg_match('/^(\d{4})-W(\d{1,2})$/', (string)$request->get('week', ''), $m) && (int)$m[2] >= 1 && (int)$m[2] <= 53) {
            $monday = (new \DateTime())->setISODate((int)$m[1], (int)$m[2]);
            $filters['week'] = sprintf('%d-W%02d', (int)$m[1], (int)$m[2]);
            $filters['date_from'] = $monday->format('Y-m-d');
            $filters['date_to'] = $monday->modify('+6 days')->format('Y-m-d');
        }
        return $this->view('pre_bl_amf/index.php', [
            'pageTitle' => 'Pré-BL AMF',
            'bls' => PreBlAmf::getBlTunisie($filters),
            'withoutBl' => PreBlAmf::getWithoutBlTunisie($filters),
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
        $result = PreBlAmf::assign((array)$request->post('bl_tunisie', []), $preBl, Auth::id(), $request->post('add_to_existing') === '1');
        $code = match ($result['status']) { 'ok' => 200, 'invalid' => 400, 'error' => 500, default => 409 };
        if ($code === 200) return Response::json(['success' => true, 'message' => $result['message']]);
        return Response::json(['error' => $result['message'], 'confirm_add' => $result['status'] === 'exists'], $code);
    }

    public function removeAjax(Request $request): Response
    {
        if ($r = $this->deny($request)) return $r;
        $n = PreBlAmf::remove((array)$request->post('bl_tunisie', []));
        if ($n === false) return Response::json(['error' => 'Erreur lors du retrait du pré-BL AMF.'], 500);
        return Response::json(['success' => true, 'message' => "Pré-BL AMF retiré ({$n} colis)."]);
    }
}
