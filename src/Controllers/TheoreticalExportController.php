<?php
// src/Controllers/TheoreticalExportController.php

namespace App\Controllers;

use App\Lib\Auth;
use App\Lib\Request;
use App\Lib\Response;
use App\Models\TheoreticalExport;
use App\Models\Site;
use App\Models\Colis;
use App\Models\PackingList;

class TheoreticalExportController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
        Auth::protect();
    }

    public function index(Request $request): Response
    {
        $this->authorize('theoretical_view_deviations');
        $data = ['pageTitle' => 'Module Exports Théoriques'];
        return $this->view('theoretical_exports/index.php', $data);
    }

    public function showImportForm(Request $request): Response
    {
        $this->authorize('theoretical_import_csv');

        $currentUser = Auth::user();
        $filters = [];
        // L'utilisateur ne peut voir que les PL ouvertes de son site (ou de tous les sites s'il est admin)
        if ($currentUser->site_id !== null && !$currentUser->hasRole('Administrateur')) {
            $filters['site_id'] = $currentUser->site_id;
        }
        $filters['status'] = 'open';
        
        $availablePackingLists = PackingList::getAll($filters, 'pl.ship_date ASC');

        $data = [
            'pageTitle' => 'Importer un Fichier Théorique d\'Expédition',
            'availablePackingLists' => $availablePackingLists,
            'request' => $request
        ];
        return $this->view('theoretical_exports/import.php', $data);
    }

    public function processImport(Request $request): Response
    {
        $this->authorize('theoretical_import_csv');

        $packingListId = $request->post('packing_list_id', '');
        $packingListId = ($packingListId === '') ? null : (int)$packingListId;
        $uploadedFile = $_FILES['theoretical_file'] ?? null;
        $currentUser = Auth::user();
        $errors = [];

        // Validation de la Packing List
        if (empty($packingListId)) {
            $errors['packing_list_id'] = 'Veuillez sélectionner une Packing List.';
        } else {
            $packingList = PackingList::findById($packingListId);
            if (!$packingList || $packingList->status !== 'open') {
                $errors['packing_list_id'] = 'La Packing List sélectionnée est invalide ou n\'est plus ouverte.';
            } elseif ($currentUser->site_id !== null && !$currentUser->hasRole('Administrateur') && $currentUser->site_id !== $packingList->site_id) {
                $errors['packing_list_id'] = "Vous n'êtes pas autorisé à importer un théorique pour cette Packing List.";
            }
        }

        // Validation du fichier (inchangée)
        if (!$uploadedFile || $uploadedFile['error'] !== UPLOAD_ERR_OK || $uploadedFile['size'] === 0) {
            $errors['file'] = 'Veuillez sélectionner un fichier CSV valide. Erreur: ' . ($uploadedFile['error'] ?? 'Fichier manquant');
        } elseif (strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $errors['file'] = 'Le fichier doit être au format CSV.';
        }

        if (!empty($errors)) {
            foreach ($errors as $error) { $this->flash(FLASH_ERROR, $error); }
            return $this->redirect('/theoretical-exports/import');
        }

        // Si la validation passe, on a un objet $packingList valide
        $now = new \DateTime();
        $shipDate = new \DateTime($packingList->ship_date);
        $importYear = (int)$shipDate->format('o');
        $importWeek = (int)$shipDate->format('W');

        // 1. Supprimer l'ancien théorique pour cette Packing List
        TheoreticalExport::deleteByPackingListId($packingList->id);
        error_log("Ancien théorique pour PL ID {$packingList->id} purgé.");

        // 2. Traiter le nouveau fichier CSV
        $fileHandle = fopen($uploadedFile['tmp_name'], 'r');
        $rowsToInsert = [];
        $lineErrors = [];
        $lineNumber = 1;
        fgetcsv($fileHandle, 0, ';'); // Ignorer l'en-tête

        while (($rowData = fgetcsv($fileHandle, 0, ';')) !== false) {
            $lineNumber++;
            if (count($rowData) < 4) { $lineErrors[] = "Ligne {$lineNumber}: Nombre de colonnes insuffisant."; continue; }
            
            $ofNumber = trim($rowData[0]);
            $orderNumber = trim($rowData[1]);
            $article_reference = trim($rowData[2]);
            $expectedQuantity = (int)trim($rowData[3]);

            if (empty($ofNumber) || empty($orderNumber) || empty($article_reference) || $expectedQuantity <= 0) {
                $lineErrors[] = "Ligne {$lineNumber}: Données invalides ou quantité non positive.";
                continue;
            }

            $rowsToInsert[] = [
                ':site_id' => $packingList->site_id,
                ':packing_list_id' => $packingList->id,
                ':import_year' => $importYear,
                ':import_week' => $importWeek,
                ':of_number' => $ofNumber,
                ':order_number' => $orderNumber,
                ':article_reference' => $article_reference,
                ':expected_quantity' => $expectedQuantity,
                ':imported_at' => $now->format('Y-m-d H:i:s'),
                ':imported_by_user_id' => $currentUser->id
            ];
        }
        fclose($fileHandle);

        $insertedCount = !empty($rowsToInsert) ? TheoreticalExport::insertBatch($rowsToInsert) : 0;

        if ($insertedCount > 0) {
            $this->flash(FLASH_SUCCESS, "{$insertedCount} lignes théoriques importées avec succès pour la PL " . htmlspecialchars($packingList->reference) . ".");
        } else {
            $this->flash(FLASH_WARNING, "Aucune nouvelle ligne n'a été importée. Vérifiez le contenu du fichier.");
        }
        if (!empty($lineErrors)) {
            $this->flash(FLASH_ERROR, "Erreurs dans le CSV (lignes ignorées): <br>" . implode("<br>", array_slice($lineErrors, 0, 10)));
        }

        return $this->redirect('/theoretical-exports/deviations?packing_list_id=' . $packingList->id);
    }

    public function showDeviations(Request $request): Response
    {
        $this->authorize('theoretical_view_deviations');
        
        $packingListIdFromQuery = $request->get('packing_list_id');
        if (empty($packingListIdFromQuery) || !ctype_digit($packingListIdFromQuery)) {
            $this->flash(FLASH_INFO, "Veuillez sélectionner une Packing List pour voir ses écarts.");
            // On pourrait afficher une page de sélection de PL ici
            return $this->redirect('/packing-lists');
        }

        $packingList = PackingList::findById((int)$packingListIdFromQuery);
        if (!$packingList) {
            $this->flash(FLASH_ERROR, "Packing List non trouvée.");
            return $this->redirect('/packing-lists');
        }

        $packingList->loadSite();

        // Vérifier les permissions
        $currentUser = Auth::user();
        if ($currentUser->site_id !== null && !$currentUser->hasRole('Administrateur') && $currentUser->site_id !== $packingList->site_id) {
            $this->flash(FLASH_ERROR, "Accès non autorisé aux écarts de cette Packing List.");
            return $this->redirect('/packing-lists');
        }

        $theoreticalData = TheoreticalExport::getByPackingListId($packingList->id);
        $scannedData = Colis::getScannedQuantitiesByPackingList($packingList->id);

        $comparisonData = [];
        $theoreticalMap = [];
        foreach ($theoreticalData as $thExport) {
            $key = $thExport->of_number . '|' . $thExport->order_number . '|' . $thExport->article_reference;
            $theoreticalMap[$key] = $thExport->expected_quantity;
        }

        $scannedMap = [];
        foreach ($scannedData as $scan) {
            $key = $scan['of_number'] . '|' . $scan['order_number'] . '|' . $scan['article_reference'];
            $scannedMap[$key] = (int)$scan['total_scanned_quantity'];
        }

        $combinedKeys = array_unique(array_merge(array_keys($theoreticalMap), array_keys($scannedMap)));
        sort($combinedKeys);

        foreach ($combinedKeys as $key) {
            list($of, $order, $article_reference_val) = explode('|', $key);
            $expected = $theoreticalMap[$key] ?? 0;
            $scanned = $scannedMap[$key] ?? 0;
            $comparisonData[] = [
                'of_number' => $of, 'order_number' => $order, 'article_reference' => $article_reference_val,
                'expected_quantity' => $expected, 'scanned_quantity' => $scanned,
                'deviation' => $scanned - $expected,
            ];
        }

        $data = [
            'pageTitle' => 'Écarts pour PL: ' . htmlspecialchars($packingList->reference),
            'comparisonData' => $comparisonData,
            'packingList' => $packingList,
            'request' => $request
        ];
        return $this->view('theoretical_exports/deviations_follow_up.php', $data);
    }
}