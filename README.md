# Rigamonti — Landing Sostenibilità

Landing istituzionale del Gruppo Rigamonti, fedelmente basata sul layout PDF annotato.

## Avvio

```bash
npm install
npm run dev
```

Build produzione: `npm run build` → cartella `dist/`.

## Deploy FTP (PHP/HTML)

```bash
npm run build:ftp
```

Carica **tutto** il contenuto di `ftp-deploy/` nella root del sito sul server PHP.

- Form → `send-report.php` → Resend → `andrea@sinaxi.it`
- Copia `config.example.php` in `config.php` e inserisci `RESEND_API_KEY` (mai su GitHub pubblico)
- Mittente di test: `onboarding@resend.dev` (con dominio verificato su Resend aggiorna `mail_from` in `config.php`)

## Note dai commenti PDF

- Font: famiglia **Jost** in `public/fonts/`
- Tre slider indicatori (infografiche ricostruite in HTML + icone)
- Switch brand → certificazioni in `public/images/certificazioni/`
- Burger menu: placeholder (navigazione futura)
- Documenti download: non ancora definiti (link disabilitati)
- Privacy / Cookie: da allineare al sito principale
