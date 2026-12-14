# CUP – Centro Unico di Prenotazione sanitario

Progetto di Informatica – I.I.S. "Olivelli-Putelli".
Base di dati relazionale (MySQL/MariaDB) e API REST in **PHP 8** (PDO, senza framework), con risposte in formato JSON.

## 1. Contenuto del progetto

```
cup-sanitario-php/
├── config/config.php            # parametri di connessione al database
├── database/
│   ├── schema.sql               # DDL: tabelle, vincoli, trigger
│   ├── seed.sql                 # dati di prova
│   ├── queries.sql              # interrogazioni SQL di esempio
│   └── install.php              # script che crea il database da riga di comando
├── public/
│   ├── index.php                # front controller: definisce le rotte dell'API
│   └── .htaccess                # riscrittura URL per Apache / XAMPP
├── src/
│   ├── Db.php                   # connessione PDO e funzioni di accesso
│   ├── Http.php                 # lettura JSON, risposte, ApiException
│   ├── Router.php               # associa metodo + URL a una funzione
│   ├── Validator.php            # validazione dei dati in ingresso
│   └── Controllers/             # logica di Pazienti, Medici, Prestazioni, Prenotazioni, Statistiche
├── tests/
│   ├── run.sh                   # reinstalla il DB, avvia il server ed esegue i test
│   └── run_tests.php            # 49 test su API e vincoli del database
└── docs/PROGETTAZIONE.md        # modello E/R, modello logico, dizionario dati, scelte progettuali
```

## 2. Requisiti

- PHP **8.1 o superiore** con le estensioni `pdo_mysql` e `mbstring` (già incluse in XAMPP)
- MySQL **8.0.16+** oppure MariaDB **10.2+** (servono per i vincoli `CHECK`)

## 3. Installazione

### Con XAMPP (Windows)
1. Copiare la cartella del progetto in `C:\xampp\htdocs\cup`.
2. Avviare **Apache** e **MySQL** dal pannello di controllo di XAMPP.
3. Aprire **phpMyAdmin** (`http://localhost/phpmyadmin`) → scheda *Importa* → importare prima `database/schema.sql`, poi `database/seed.sql`.
4. L'API è raggiungibile su `http://localhost/cup/public/`
   (esempio: `http://localhost/cup/public/pazienti`).

### Da riga di comando (qualsiasi sistema)
```bash
# 1. creare il database e caricare i dati di prova
php database/install.php

# 2. avviare il server di sviluppo di PHP
php -S 127.0.0.1:8000 -t public

# 3. provare l'API
curl http://127.0.0.1:8000/prenotazioni
```
Se l'utente MySQL non è `root` senza password, impostare le variabili d'ambiente
`CUP_DB_HOST`, `CUP_DB_PORT`, `CUP_DB_NAME`, `CUP_DB_USER`, `CUP_DB_PASS`
oppure modificare `config/config.php`.

### Test automatici
```bash
bash tests/run.sh
```
Lo script reinstalla il database, avvia il server ed esegue i test (API + vincoli applicati direttamente dal database).
**Attenzione:** i test cancellano e ricreano il database `cup_sanitario`.

## 4. Come sono implementati i vincoli

| N. | Vincolo della traccia | Dove e come |
|----|-----------------------|-------------|
| 1 | Paziente: CF di 16 caratteri (chiave), sesso M/F, telefono obbligatorio, e-mail facoltativa ma univoca | `PRIMARY KEY`, `CHECK (CHAR_LENGTH(codice_fiscale)=16)`, `CHECK (sesso IN ('M','F'))`, `telefono NOT NULL`, `UNIQUE (email)` (i valori `NULL` possono ripetersi) |
| 2 | Medico: codice numerico, e-mail istituzionale univoca | `id_medico INT UNSIGNED PRIMARY KEY`, `email NOT NULL UNIQUE` |
| 3 | Prestazione: durata tra 5 e 180 minuti, ticket mai negativo | `CHECK (durata_min BETWEEN 5 AND 180)`, `CHECK (ticket_eur >= 0)` |
| 4 | Medico ↔ prestazione: associazione molti-a-molti | tabella `abilitazione` con chiave primaria composta e due chiavi esterne |
| 5 | Prenotazione: priorità U/B/D/P, stato (default *Prenotata*), visita successiva alla registrazione | `CHECK (priorita IN …)`, `CHECK (stato IN …)`, `DEFAULT 'Prenotata'`, `CHECK (data_visita > data_registrazione)` |
| 6 | Ogni prenotazione ha 1 paziente, 1 prestazione, 1 medico | tre chiavi esterne `NOT NULL` (`ON DELETE RESTRICT`: non si cancella chi ha prenotazioni) |
| 7 | Un medico non può avere due prenotazioni nello stesso giorno alla stessa ora | `UNIQUE (id_medico, data_visita, ora_visita)` |
| + | Il medico prenotato deve essere abilitato alla prestazione (coerenza tra i vincoli 4 e 6) | trigger `trg_pren_abilitazione_ins/_upd` + controllo nell'API |

I vincoli sono definiti **nel database** (e quindi valgono per qualunque applicazione) e **ripetuti nell'API**
per restituire messaggi di errore chiari all'utente.

## 5. Endpoint dell'API

| Metodo | URL | Descrizione |
|--------|-----|-------------|
| GET | `/pazienti` (`?cognome=`) | elenco pazienti |
| POST | `/pazienti` | crea un paziente |
| GET / PATCH / DELETE | `/pazienti/{cf}` | leggi / modifica / elimina |
| GET | `/pazienti/{cf}/prenotazioni` (`?stato=`) | prenotazioni di un paziente |
| GET | `/medici` (`?specializzazione=`) | elenco medici |
| POST | `/medici` | crea un medico |
| GET / DELETE | `/medici/{id}` | leggi (con prestazioni abilitate) / elimina |
| GET | `/medici/{id}/agenda?giorno=AAAA-MM-GG` | agenda giornaliera del medico |
| PUT / DELETE | `/medici/{id}/prestazioni/{codice}` | abilita / disabilita il medico a una prestazione |
| GET | `/prestazioni` (`?branca=`) | elenco prestazioni |
| POST | `/prestazioni` | crea una prestazione |
| GET / DELETE | `/prestazioni/{codice}` | leggi (con medici abilitati) / elimina |
| GET | `/prenotazioni` (`?stato=&priorita=&dal=&al=`) | elenco prenotazioni con filtri |
| POST | `/prenotazioni` | crea una prenotazione (stato iniziale *Prenotata*) |
| GET / DELETE | `/prenotazioni/{numero}` | leggi / elimina |
| PATCH | `/prenotazioni/{numero}/stato` | cambia stato: Prenotata, Eseguita, Annullata |
| GET | `/statistiche/prestazioni`, `/statistiche/stati` | conteggi |

### Codici di risposta HTTP
`200` OK · `201` creato · `204` eliminato (senza corpo) · `400` JSON non valido · `404` risorsa non trovata ·
`405` metodo non consentito · `409` conflitto (vincolo del database violato) · `422` dati non validi · `500` errore interno.

Gli errori hanno sempre la forma `{"errore": "messaggio"}`.

### Esempi

Creare un paziente:
```bash
curl -X POST http://127.0.0.1:8000/pazienti -H "Content-Type: application/json" -d '{
  "codice_fiscale": "NRELCU95M15B157P", "cognome": "Neri", "nome": "Luca",
  "data_nascita": "1995-08-15", "sesso": "M", "telefono": "3331234567"
}'
```

Creare una prenotazione (`data_registrazione` è facoltativa: se manca vale la data di oggi):
```bash
curl -X POST http://127.0.0.1:8000/prenotazioni -H "Content-Type: application/json" -d '{
  "data_visita": "2027-02-10", "ora_visita": "09:00", "priorita": "B", "ambulatorio": "A2",
  "codice_fiscale": "RSSMRA80A01B157K", "codice_prestazione": "VCARD01", "id_medico": 1
}'
```

Segnare una prenotazione come eseguita:
```bash
curl -X PATCH http://127.0.0.1:8000/prenotazioni/1/stato -H "Content-Type: application/json" -d '{"stato":"Eseguita"}'
```

## 6. Note sulle scelte fatte

- **"Successiva alla registrazione"** è stata interpretata come *data della visita strettamente maggiore della data di registrazione*.
  Per ammettere anche lo stesso giorno basta sostituire `>` con `>=` in `schema.sql` e in `PrenotazioneController::crea()`.
- **Data e ora della visita** sono due colonne (`data_visita`, `ora_visita`), così il vincolo 7 è una semplice `UNIQUE`.
- Le **prenotazioni non si cancellano** quando si elimina un paziente, un medico o una prestazione (`RESTRICT`): per lo storico è preferibile
  impostare lo stato *Annullata*.
- Le query usano sempre **prepared statement** (nessuna concatenazione di input nell'SQL) per prevenire la *SQL injection*.
