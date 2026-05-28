<?php
// config/database.php

/**
 * Fichier de configuration pour la connexion à la base de données.
 */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'packing_list_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: '');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

/**
 * Data Source Name (DSN) pour PDO.
 * Construit à partir des constantes ci-dessus.
 */
define('DB_DSN', "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET);

/**
 * Options pour la connexion PDO.
 */
define('PDO_OPTIONS', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Lancer des exceptions en cas d'erreur SQL
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Récupérer les résultats sous forme de tableau associatif par défaut
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Désactiver l'émulation des requêtes préparées pour une vraie préparation
]);

/**
 * Fonction pour obtenir une instance de connexion PDO.
 * Utilise un pattern Singleton basique pour ne créer qu'une seule instance.
 *
 * @return PDO L'instance de la connexion PDO.
 * @throws PDOException Si la connexion échoue.
 */
function getPDO(): PDO
{
    // Variable statique pour stocker l'instance de PDO
    static $pdoInstance = null;

    // Si l'instance n'a pas encore été créée
    if ($pdoInstance === null) {
        try {
            // Créer une nouvelle instance de PDO
            $pdoInstance = new PDO(DB_DSN, DB_USER, DB_PASSWORD, PDO_OPTIONS);
        } catch (PDOException $e) {
            // En cas d'échec de la connexion, afficher un message d'erreur et arrêter le script.
            // En production, vous voudrez peut-être logger cette erreur et afficher un message plus générique.
            error_log("Erreur de connexion à la base de données : " . $e->getMessage());
            die("Erreur de connexion à la base de données. Veuillez vérifier la configuration ou contacter l'administrateur.");
        }
    }

    // Retourner l'instance de PDO
    return $pdoInstance;
}
