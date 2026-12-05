-- ============================================================
-- GESTION FINANCIÈRE CP2i — Schéma SQL
-- ============================================================

CREATE TABLE IF NOT EXISTS cp2i_finance_entrees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    categorie ENUM('parrain','sponsor','soutien','coordination','autre') NOT NULL,
    libelle VARCHAR(255) NOT NULL,
    montant DECIMAL(12,0) NOT NULL DEFAULT 0,
    statut ENUM('promesse','encaisse','annule') NOT NULL DEFAULT 'promesse',
    date_entree DATE DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cp2i_finance_depenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    categorie ENUM('prestations','photo_video','trophees','restauration','impression','transport','logistique','prix_financiers','divers') NOT NULL,
    libelle VARCHAR(255) NOT NULL,
    montant_prevu DECIMAL(12,0) NOT NULL DEFAULT 0,
    montant_reel DECIMAL(12,0) DEFAULT NULL,
    statut ENUM('prevu','paye','annule') NOT NULL DEFAULT 'prevu',
    date_depense DATE DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Données initiales 4e édition (TDR)
INSERT INTO cp2i_finance_depenses (edition_id, categorie, libelle, montant_prevu, statut) VALUES
(2, 'prestations',  'Sonorisation, théâtre, déclamation, modérateurs', 150000, 'prevu'),
(2, 'photo_video',  'Photographe / vidéaste',                           50000,  'prevu'),
(2, 'trophees',     'Trophées artistiques ×5',                          125000, 'prevu'),
(2, 'restauration', 'Cocktail de clôture — 200 personnes',              150000, 'prevu'),
(2, 'restauration', 'Eau + traiteur (jus et boissons) — 200 personnes', 100000, 'prevu'),
(2, 'impression',   'Médailles personnalisées ×5',                      10000,  'prevu'),
(2, 'impression',   'Attestations de participation et de reconnaissance',35000,  'prevu'),
(2, 'impression',   'Tableaux PVC textes finalistes ×5',                40000,  'prevu');
