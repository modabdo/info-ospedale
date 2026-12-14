-- =====================================================================
--  CUP - Centro Unico di Prenotazione  |  Schema fisico MySQL / MariaDB
--  I.I.S. "Olivelli-Putelli" - Informatica
--  Importabile da phpMyAdmin, da riga di comando (mysql < schema.sql)
--  oppure con:  php database/install.php
-- =====================================================================
CREATE DATABASE IF NOT EXISTS cup_sanitario
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cup_sanitario;

DROP TABLE IF EXISTS prenotazione;
DROP TABLE IF EXISTS abilitazione;
DROP TABLE IF EXISTS prestazione;
DROP TABLE IF EXISTS medico;
DROP TABLE IF EXISTS paziente;

-- Vincolo 1 --------------------------------------------------------------
CREATE TABLE paziente (
    codice_fiscale CHAR(16)     NOT NULL,
    cognome        VARCHAR(50)  NOT NULL,
    nome           VARCHAR(50)  NOT NULL,
    data_nascita   DATE         NOT NULL,
    sesso          CHAR(1)      NOT NULL,
    telefono       VARCHAR(20)  NOT NULL,              -- obbligatorio
    email          VARCHAR(100) NULL,                  -- facoltativa
    CONSTRAINT pk_paziente   PRIMARY KEY (codice_fiscale),
    CONSTRAINT uq_paz_email  UNIQUE (email),           -- se presente non si ripete (i NULL sono ammessi)
    CONSTRAINT ck_paz_cf     CHECK (CHAR_LENGTH(codice_fiscale) = 16),
    CONSTRAINT ck_paz_sesso  CHECK (sesso IN ('M','F'))
) ENGINE=InnoDB;

-- Vincolo 2 --------------------------------------------------------------
CREATE TABLE medico (
    id_medico        INT UNSIGNED NOT NULL,            -- codice interno numerico
    cognome          VARCHAR(50)  NOT NULL,
    nome             VARCHAR(50)  NOT NULL,
    specializzazione VARCHAR(80)  NOT NULL,
    email            VARCHAR(100) NOT NULL,            -- e-mail istituzionale
    CONSTRAINT pk_medico     PRIMARY KEY (id_medico),
    CONSTRAINT uq_med_email  UNIQUE (email)
) ENGINE=InnoDB;

-- Vincolo 3 --------------------------------------------------------------
CREATE TABLE prestazione (
    codice      VARCHAR(10)  NOT NULL,                 -- alfanumerico
    descrizione VARCHAR(150) NOT NULL,
    branca      VARCHAR(80)  NOT NULL,
    durata_min  SMALLINT     NOT NULL,
    ticket_eur  DECIMAL(8,2) NOT NULL,                 -- 0 se esente
    CONSTRAINT pk_prestazione PRIMARY KEY (codice),
    CONSTRAINT ck_pre_durata  CHECK (durata_min BETWEEN 5 AND 180),
    CONSTRAINT ck_pre_ticket  CHECK (ticket_eur >= 0)
) ENGINE=InnoDB;

-- Vincolo 4: associazione N:M medico <-> prestazione ------------------------
CREATE TABLE abilitazione (
    id_medico          INT UNSIGNED NOT NULL,
    codice_prestazione VARCHAR(10)  NOT NULL,
    CONSTRAINT pk_abilitazione PRIMARY KEY (id_medico, codice_prestazione),
    CONSTRAINT fk_abil_medico  FOREIGN KEY (id_medico)
        REFERENCES medico (id_medico)       ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_abil_prest   FOREIGN KEY (codice_prestazione)
        REFERENCES prestazione (codice)     ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- Vincoli 5, 6, 7 -----------------------------------------------------------
CREATE TABLE prenotazione (
    numero             INT UNSIGNED NOT NULL AUTO_INCREMENT,   -- numero progressivo
    data_registrazione DATE         NOT NULL DEFAULT (CURDATE()),
    data_visita        DATE         NOT NULL,
    ora_visita         TIME         NOT NULL,
    priorita           CHAR(1)      NOT NULL,
    stato              VARCHAR(10)  NOT NULL DEFAULT 'Prenotata',
    ambulatorio        VARCHAR(10)  NOT NULL,
    codice_fiscale     CHAR(16)     NOT NULL,
    codice_prestazione VARCHAR(10)  NOT NULL,
    id_medico          INT UNSIGNED NOT NULL,
    CONSTRAINT pk_prenotazione PRIMARY KEY (numero),
    CONSTRAINT ck_pren_prio    CHECK (priorita IN ('U','B','D','P')),
    CONSTRAINT ck_pren_stato   CHECK (stato IN ('Prenotata','Eseguita','Annullata')),
    CONSTRAINT ck_pren_date    CHECK (data_visita > data_registrazione),
    CONSTRAINT uq_pren_medico_slot UNIQUE (id_medico, data_visita, ora_visita),   -- vincolo 7
    CONSTRAINT fk_pren_paz     FOREIGN KEY (codice_fiscale)
        REFERENCES paziente (codice_fiscale) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pren_prest   FOREIGN KEY (codice_prestazione)
        REFERENCES prestazione (codice)      ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pren_med     FOREIGN KEY (id_medico)
        REFERENCES medico (id_medico)        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_pren_data (data_visita)
) ENGINE=InnoDB;

-- Coerenza tra vincoli 4 e 6: il medico deve essere abilitato alla prestazione prenotata
DELIMITER $$
CREATE TRIGGER trg_pren_abilitazione_ins BEFORE INSERT ON prenotazione
FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM abilitazione
                   WHERE id_medico = NEW.id_medico
                     AND codice_prestazione = NEW.codice_prestazione) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Il medico non risulta abilitato a erogare la prestazione';
    END IF;
END$$

CREATE TRIGGER trg_pren_abilitazione_upd BEFORE UPDATE ON prenotazione
FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM abilitazione
                   WHERE id_medico = NEW.id_medico
                     AND codice_prestazione = NEW.codice_prestazione) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Il medico non risulta abilitato a erogare la prestazione';
    END IF;
END$$
DELIMITER ;
