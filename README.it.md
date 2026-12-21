<p align="center"><img src="assets/favicon.svg" alt="" width="72" height="72"></p>

# Fondak

**Uno strumento web leggero per gestire i database, per PostgreSQL.** Sfogli, modifichi, interroghi, esporti e importi da qualsiasi browser, anche dal telefono. Si installa in un attimo: copi la cartella su un server web con PHP e la apri. Niente servizi sempre attivi, niente compilazione.

> Stato: **sviluppo iniziale** · Licenza: **GPL-2.0-or-later** · 🇬🇧 [Read in English](./README.md) · [fondak.it](https://fondak.it)

Il nome viene dal *fondaco*, il magazzino dove i mercanti veneziani custodivano e inventariavano le merci.

## Funzioni

- Accesso con un utente PostgreSQL; i server sono elencati nella configurazione e non se ne possono raggiungere altri.
- Database, schemi, tabelle e viste con stima delle righe e dimensioni.
- Griglia dei dati con pagine, ordinamento e filtri per colonna (`testo`, `=valore`, `>10`, `NULL`, `!NULL`).
- Inserimento, modifica ed eliminazione delle righe (tabelle con chiave primaria), sempre con conferma; modalità di sola lettura imposta da PostgreSQL stesso.
- Struttura: colonne, tipi, valori predefiniti, indici, vincoli, chiavi esterne nei due sensi, policy di Row Level Security, definizione delle viste.
- Console SQL: più istruzioni insieme, un risultato per istruzione, tempi, avvisi del server, errori con riga e colonna.
- Esportazione di una tabella in CSV o in `INSERT` SQL (in streaming, di qualsiasi dimensione); del database intero con `pg_dump` se presente.
- Importazione di file SQL, anche di `pg_dump` in formato testo con blocchi `COPY` e `.gz`, in un’unica transazione e senza `psql`.
- Italiano e inglese, tema chiaro e scuro, adatto al telefono.
- **Conosce Cleitext:** riconosce i database di [Cleitext](https://github.com/faghy/cleitext), le cui tabelle multi-sito sono protette dalla Row Level Security, e imposta il sito scelto (`app.site_id`) su ogni richiesta: così le tabelle non appaiono vuote. Avvisa per ogni tabella con Row Level Security.

## Requisiti

- PHP **8.2 o successivo** (consigliato 8.6) con le estensioni `pgsql` e `openssl` (`zlib` per importare i `.gz`, `mbstring` per la posizione degli errori).
- Un server web con PHP: Apache, nginx con PHP-FPM, Plesk, oppure `php -S` per una prova locale.
- Facoltativo: `pg_dump` per esportare il database intero.

## Installazione

```sh
git clone https://github.com/faghy/fondak.git /var/www/fondak
cp /var/www/fondak/config.sample.php /var/www/fondak/config.php   # poi modificalo
```

Apri l’indirizzo della cartella e accedi. In `config.php` tutto è facoltativo; per tenerlo fuori dalla webroot indica il percorso nella variabile d’ambiente `FONDAK_CONFIG`.

Devono essere raggiungibili solo `index.php` e `assets/`. Con Apache bastano i file `.htaccess` inclusi; con nginx:

```nginx
location ~ ^/fondak/(src|templates|lang|config.*\.php|.*\.md) { return 404; }
```

Usa Fondak solo in HTTPS: gestisce password di database.

## Integrazione

Un programma ospite, come l’estensione per Plesk, può far girare Fondak con il proprio accesso: implementa `Fondak\Host` (i database che il visitatore può aprire e un account per ciascuno, con l’eventuale ruolo da assumere) e chiama `Fondak\App::run($host, $settings)`. Fondak allora non mostra la pagina di accesso e chiede all’ospite a ogni richiesta. Vedi `src/Host.php`.

I collegamenti possono aprire direttamente un database: `?db=<nome>`, con `&site=<slug o UUID>` per un sito Cleitext. Aggiungendo `&lock=1` la finestra resta su quel database (e su quel sito, se indicato): la scelta viene nascosta e ogni collegamento la mantiene. È una comodità, non un permesso: ciò che si può aprire lo decide l’accesso.

## Sicurezza

- L’accesso si può limitare a indirizzi IP o reti scelti (`allow`), come l’accesso remoto di MySQL: tutti gli altri ricevono 403 prima di qualsiasi pagina. Dietro un reverse proxy indicalo in `trusted_proxies`: gli header inoltrati da chiunque altro vengono ignorati.
- Le password non sono mai salvate in chiaro né negli indirizzi: la sessione le tiene cifrate (AES-256-GCM) con una chiave che sta solo in un cookie `HttpOnly`.
- Cookie di sessione rigorosi (`SameSite=Strict`), scadenza per inattività e assoluta, token CSRF su ogni modifica, limite ai tentativi di accesso.
- Ogni query interna invia i valori separati dall’SQL (`pg_query_params`) e protegge i nomi con le regole del server.
- Content Security Policy rigorosa: nessuno script o stile inline, nessuna risorsa di terzi.
- La sola lettura imposta `default_transaction_read_only` sulla connessione: è il database a rifiutare le scritture, non solo l’interfaccia.

Hai trovato una vulnerabilità? Leggi [SECURITY.md](./SECURITY.md).

---

© Serafino Christian · GPL-2.0-or-later. PostgreSQL è un marchio della PostgreSQL Community Association; Fondak è un progetto indipendente.
