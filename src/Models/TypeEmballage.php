<?php
// src/Models/TypeEmballage.php

namespace App\Models;

use PDO;
use PDOException;

/**
 * Types d'emballage (table types_emballage) : palettes, cartons, couvercles.
 */
class TypeEmballage
{
    public const CATEGORIES = ['palette', 'carton', 'couvercle'];

    /** @var array<int, string>|null Libellés par id (cache de la requête en cours) */
    private static ?array $libelles = null;

    /** Types actifs d'une catégorie, dans l'ordre de la table (id) : [['id' => .., 'code' => .., 'libelle' => ..], ...] */
    public static function getActifs(string $categorie): array
    {
        if (!in_array($categorie, self::CATEGORIES, true)) return [];
        try {
            $stmt = getPDO()->prepare("SELECT id, code, libelle FROM types_emballage WHERE categorie = ? AND actif = 1 ORDER BY id"); // ordre de la table : P1, P2, P3…
            $stmt->execute([$categorie]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("TypeEmballage::getActifs({$categorie}) : " . $e->getMessage());
            return [];
        }
    }

    /** Vrai si l'id correspond à un type actif de la catégorie donnée. */
    public static function estActif(int $id, string $categorie): bool
    {
        try {
            $stmt = getPDO()->prepare("SELECT 1 FROM types_emballage WHERE id = ? AND categorie = ? AND actif = 1");
            $stmt->execute([$id, $categorie]);
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("TypeEmballage::estActif({$id}) : " . $e->getMessage());
            return false;
        }
    }

    /** Libellé d'un type (actif ou non), null si inconnu ou non renseigné. */
    public static function libelle(?int $id): ?string
    {
        if ($id === null) return null;
        if (self::$libelles === null) {
            self::$libelles = [];
            try {
                foreach (getPDO()->query("SELECT id, libelle FROM types_emballage") as $r) {
                    self::$libelles[(int)$r['id']] = (string)$r['libelle'];
                }
            } catch (PDOException $e) {
                error_log("TypeEmballage::libelle : " . $e->getMessage());
            }
        }
        return self::$libelles[$id] ?? null;
    }
}
