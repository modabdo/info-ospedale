-- Interrogazioni SQL di esempio
USE cup_sanitario;

-- 1) Prenotazioni attive di un paziente, con prestazione e medico
SELECT p.numero, p.data_visita, p.ora_visita, pr.descrizione AS prestazione,
       CONCAT(m.cognome, ' ', m.nome) AS medico, p.ambulatorio
FROM prenotazione p
JOIN prestazione pr ON pr.codice = p.codice_prestazione
JOIN medico m       ON m.id_medico = p.id_medico
WHERE p.codice_fiscale = 'RSSMRA80A01B157K' AND p.stato = 'Prenotata';

-- 2) Agenda di un medico in una data
SELECT ora_visita, codice_fiscale, codice_prestazione, ambulatorio
FROM prenotazione
WHERE id_medico = 1 AND data_visita = '2026-12-20' AND stato <> 'Annullata'
ORDER BY ora_visita;

-- 3) Numero di prenotazioni per prestazione (anche quelle mai prenotate)
SELECT pr.descrizione, COUNT(p.numero) AS n_prenotazioni
FROM prestazione pr LEFT JOIN prenotazione p ON p.codice_prestazione = pr.codice
GROUP BY pr.codice, pr.descrizione
ORDER BY n_prenotazioni DESC;

-- 4) Incasso dei ticket delle prestazioni eseguite
SELECT SUM(pr.ticket_eur) AS incasso
FROM prenotazione p JOIN prestazione pr ON pr.codice = p.codice_prestazione
WHERE p.stato = 'Eseguita';

-- 5) Pazienti senza alcuna prenotazione
SELECT * FROM paziente
WHERE codice_fiscale NOT IN (SELECT codice_fiscale FROM prenotazione);

-- 6) Medici abilitati a una prestazione
SELECT m.* FROM medico m
JOIN abilitazione a ON a.id_medico = m.id_medico
WHERE a.codice_prestazione = 'VCARD01';

-- 7) Prenotazioni urgenti ancora da eseguire
SELECT * FROM prenotazione WHERE priorita = 'U' AND stato = 'Prenotata';
