-- Dati di prova
USE cup_sanitario;

INSERT INTO paziente (codice_fiscale, cognome, nome, data_nascita, sesso, telefono, email) VALUES
('RSSMRA80A01B157K', 'Rossi',   'Mario',    '1980-01-01', 'M', '3331112233', 'mario.rossi@example.it'),
('VRDLRA92C45B157X', 'Verdi',   'Laura',    '1992-03-05', 'F', '3334445566', NULL),
('BNCGPP75D10H501Z', 'Bianchi', 'Giuseppe', '1975-04-10', 'M', '3337778899', 'g.bianchi@example.it');

INSERT INTO medico (id_medico, cognome, nome, specializzazione, email) VALUES
(1, 'Ferrari', 'Elena', 'Cardiologia', 'e.ferrari@asst.example.it'),
(2, 'Conti',   'Marco', 'Radiologia',  'm.conti@asst.example.it'),
(3, 'Greco',   'Sara',  'Cardiologia', 's.greco@asst.example.it');

INSERT INTO prestazione (codice, descrizione, branca, durata_min, ticket_eur) VALUES
('VCARD01', 'Visita cardiologica',                          'Cardiologia', 30, 36.15),
('ECGRF01', 'Elettrocardiogramma',                          'Cardiologia', 20, 17.50),
('ECOADD1', 'Ecografia addome',                             'Radiologia',  25, 36.15),
('VCARD02', 'Visita cardiologica di controllo (esente)',    'Cardiologia', 20,  0.00);

INSERT INTO abilitazione (id_medico, codice_prestazione) VALUES
(1, 'VCARD01'), (1, 'ECGRF01'), (1, 'VCARD02'),
(2, 'ECOADD1'),
(3, 'VCARD01'), (3, 'ECGRF01');

INSERT INTO prenotazione
 (data_registrazione, data_visita, ora_visita, priorita, stato, ambulatorio, codice_fiscale, codice_prestazione, id_medico) VALUES
('2026-12-01', '2026-12-20', '09:00', 'B', 'Prenotata', 'A2', 'RSSMRA80A01B157K', 'VCARD01', 1),
('2026-12-02', '2026-12-21', '10:30', 'D', 'Prenotata', 'B1', 'VRDLRA92C45B157X', 'ECOADD1', 2),
('2026-11-10', '2026-11-25', '08:30', 'U', 'Eseguita',  'A2', 'BNCGPP75D10H501Z', 'ECGRF01', 3);
