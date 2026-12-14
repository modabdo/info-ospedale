# Progettazione della base di dati – CUP

## 1. Analisi dei requisiti

L'azienda sanitaria vuole informatizzare il CUP per gestire le prenotazioni di visite ed esami ambulatoriali.

**Entità individuate:** Paziente, Medico, Prestazione, Prenotazione.
**Associazioni:** *Abilitazione* (Medico–Prestazione, N:M) e le tre associazioni che collegano la Prenotazione a Paziente, Medico e Prestazione (1:N).

## 2. Schema concettuale (E/R)

```mermaid
erDiagram
    PAZIENTE {
        char16 codice_fiscale PK
        string cognome
        string nome
        date   data_nascita
        char1  sesso
        string telefono
        string email "facoltativa, univoca"
    }
    MEDICO {
        int    id_medico PK
        string cognome
        string nome
        string specializzazione
        string email "univoca"
    }
    PRESTAZIONE {
        string codice PK
        string descrizione
        string branca
        int    durata_min "5-180"
        decimal ticket_eur ">= 0"
    }
    PRENOTAZIONE {
        int    numero PK
        date   data_registrazione
        date   data_visita
        time   ora_visita
        char1  priorita "U,B,D,P"
        string stato "Prenotata, Eseguita, Annullata"
        string ambulatorio
    }

    PAZIENTE    ||--o{ PRENOTAZIONE : "effettua"
    MEDICO      ||--o{ PRENOTAZIONE : "e assegnato a"
    PRESTAZIONE ||--o{ PRENOTAZIONE : "riguarda"
    MEDICO      }o--|{ PRESTAZIONE  : "e abilitato a erogare"
```

### Cardinalità

| Associazione | Cardinalità | Motivazione |
|---|---|---|
| Paziente – Prenotazione | (0,N) – (1,1) | un paziente può avere molte prenotazioni, anche nessuna; ogni prenotazione riguarda un solo paziente |
| Medico – Prenotazione | (0,N) – (1,1) | idem per il medico |
| Prestazione – Prenotazione | (0,N) – (1,1) | idem per la prestazione |
| Medico – Prestazione (Abilitazione) | (1,N) – (1,N) | un medico eroga una o più prestazioni; una prestazione può essere erogata da uno o più medici |

## 3. Schema logico (ristrutturazione e traduzione)

Regole applicate:
- ogni entità diventa una tabella;
- le associazioni 1:N diventano una **chiave esterna** dal lato "N" (Prenotazione);
- l'associazione N:M diventa una **tabella ponte** con chiave primaria composta.

Notazione: <u>chiave primaria</u>, *chiave esterna* → tabella.

- **paziente**(<u>codice_fiscale</u>, cognome, nome, data_nascita, sesso, telefono, email)
- **medico**(<u>id_medico</u>, cognome, nome, specializzazione, email)
- **prestazione**(<u>codice</u>, descrizione, branca, durata_min, ticket_eur)
- **abilitazione**(<u>*id_medico*</u> → medico, <u>*codice_prestazione*</u> → prestazione)
- **prenotazione**(<u>numero</u>, data_registrazione, data_visita, ora_visita, priorita, stato, ambulatorio,
  *codice_fiscale* → paziente, *codice_prestazione* → prestazione, *id_medico* → medico)

**Vincoli di integrità referenziale:** `ON UPDATE CASCADE` ovunque; `ON DELETE CASCADE` per la tabella ponte
(se un medico o una prestazione scompare, scompare anche l'abilitazione); `ON DELETE RESTRICT` per la prenotazione
(non si possono cancellare pazienti, medici e prestazioni che hanno prenotazioni).

**Normalizzazione:** tutte le tabelle sono in **terza forma normale** (3FN): gli attributi sono atomici e dipendono
soltanto dalla chiave primaria, senza dipendenze transitive. Il dato "ticket" dipende dalla prestazione, non dalla
prenotazione, quindi è memorizzato in `prestazione`.

## 4. Dizionario dei dati

### paziente
| Colonna | Tipo | Vincoli | Note |
|---|---|---|---|
| codice_fiscale | CHAR(16) | PK, CHECK lunghezza = 16 | identificativo |
| cognome, nome | VARCHAR(50) | NOT NULL | |
| data_nascita | DATE | NOT NULL | |
| sesso | CHAR(1) | NOT NULL, CHECK IN ('M','F') | |
| telefono | VARCHAR(20) | NOT NULL | obbligatorio |
| email | VARCHAR(100) | UNIQUE, NULL ammesso | facoltativa; se presente non si ripete |

### medico
| Colonna | Tipo | Vincoli | Note |
|---|---|---|---|
| id_medico | INT UNSIGNED | PK | codice interno numerico |
| cognome, nome | VARCHAR(50) | NOT NULL | |
| specializzazione | VARCHAR(80) | NOT NULL | |
| email | VARCHAR(100) | NOT NULL, UNIQUE | e-mail istituzionale |

### prestazione
| Colonna | Tipo | Vincoli | Note |
|---|---|---|---|
| codice | VARCHAR(10) | PK | alfanumerico (es. `VCARD01`) |
| descrizione | VARCHAR(150) | NOT NULL | |
| branca | VARCHAR(80) | NOT NULL | branca specialistica |
| durata_min | SMALLINT | NOT NULL, CHECK 5–180 | durata prevista in minuti |
| ticket_eur | DECIMAL(8,2) | NOT NULL, CHECK ≥ 0 | 0 se esente |

### abilitazione
| Colonna | Tipo | Vincoli |
|---|---|---|
| id_medico | INT UNSIGNED | PK (parte), FK → medico |
| codice_prestazione | VARCHAR(10) | PK (parte), FK → prestazione |

### prenotazione
| Colonna | Tipo | Vincoli | Note |
|---|---|---|---|
| numero | INT UNSIGNED | PK, AUTO_INCREMENT | numero progressivo |
| data_registrazione | DATE | NOT NULL, DEFAULT oggi | |
| data_visita | DATE | NOT NULL, CHECK > data_registrazione | |
| ora_visita | TIME | NOT NULL | |
| priorita | CHAR(1) | NOT NULL, CHECK IN ('U','B','D','P') | |
| stato | VARCHAR(10) | NOT NULL, DEFAULT 'Prenotata', CHECK IN (…) | |
| ambulatorio | VARCHAR(10) | NOT NULL | es. `A2` |
| codice_fiscale | CHAR(16) | NOT NULL, FK → paziente | |
| codice_prestazione | VARCHAR(10) | NOT NULL, FK → prestazione | |
| id_medico | INT UNSIGNED | NOT NULL, FK → medico | |
| — | — | UNIQUE (id_medico, data_visita, ora_visita) | vincolo 7 |

## 5. Vincoli non esprimibili con un semplice CHECK

Il vincolo "il medico assegnato deve essere abilitato alla prestazione prenotata" coinvolge più tabelle:
un `CHECK` non può interrogare altre tabelle, quindi è implementato con due **trigger** (`BEFORE INSERT` e `BEFORE UPDATE`
su `prenotazione`) che sollevano un errore con `SIGNAL SQLSTATE '45000'`.

## 6. Architettura dell'applicazione

```
Client (curl, browser, app)  --HTTP/JSON-->  public/index.php (front controller)
                                                   │
                                              Router ──> Controller ──> Validator
                                                                  │
                                                                 Db (PDO) ──> MySQL/MariaDB
```

- **Router**: sceglie il controller in base a metodo HTTP e URL.
- **Validator**: controlla e normalizza i dati ricevuti (errore `422` se non validi).
- **Controller**: applica le regole di business e compone la risposta JSON.
- **Db**: esegue query con prepared statement; gli errori del database (chiavi duplicate, `CHECK`, trigger, chiavi esterne)
  vengono tradotti in risposte `409` con un messaggio comprensibile.
