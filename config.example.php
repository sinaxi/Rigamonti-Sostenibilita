<?php
/**
 * Copia questo file come config.php e inserisci la API key Resend.
 * config.php NON va in git / NON va su GitHub pubblico.
 */
return [
  'resend_api_key' => 're_xxxxxxxx',
  'mail_to' => 'andrea@sinaxi.it',
  // Con dominio verificato su Resend: es. "Rigamonti <noreply@tuodominio.it>"
  // Finché usi solo il dominio di test Resend:
  'mail_from' => 'Rigamonti Sostenibilità <onboarding@resend.dev>',
  'mail_subject' => 'Richiesta Report di Sostenibilità 2025',
];
