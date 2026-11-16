-- Migration : code postal de livraison confirmé (ou corrigé) lors de l'attribution d'un BLC AMF.
-- Un seul code par BLC : il est recopié sur tous les colis du BLC. Le code postal du colis (étiquette) reste inchangé.
-- Les BLC existants restent à NULL (la page affiche alors le code postal des colis).
-- A appliquer manuellement apres sauvegarde de la base.

ALTER TABLE blc_amf
  ADD COLUMN delivery_postal_code VARCHAR(20) NULL DEFAULT NULL
      COMMENT 'Code postal de livraison confirmé à l''attribution du BLC (un seul par BLC)' AFTER blc_amf;
