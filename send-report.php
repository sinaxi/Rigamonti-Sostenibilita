<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  header('Access-Control-Allow-Methods: POST, OPTIONS');
  header('Access-Control-Allow-Headers: Content-Type');
  http_response_code(204);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Metodo non consentito']);
  exit;
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Configurazione assente (config.php)']);
  exit;
}

$config = require $configPath;
$apiKey = trim((string) ($config['resend_api_key'] ?? ''));
$mailTo = trim((string) ($config['mail_to'] ?? 'andrea@sinaxi.it'));
$mailFrom = trim((string) ($config['mail_from'] ?? 'Rigamonti Sostenibilità <onboarding@resend.dev>'));
$mailSubject = trim((string) ($config['mail_subject'] ?? 'Richiesta Report di Sostenibilità 2025'));

if ($apiKey === '' || str_starts_with($apiKey, 're_xxx')) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'RESEND_API_KEY non configurata']);
  exit;
}

$raw = file_get_contents('php://input');
$data = [];
$contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== false) {
  $data = json_decode($raw ?: '{}', true) ?: [];
} else {
  $data = $_POST;
}

$nome = trim((string) ($data['nome'] ?? ''));
$cognome = trim((string) ($data['cognome'] ?? ''));
$email = trim((string) ($data['email'] ?? ''));
$privacy = $data['privacy'] ?? false;
$privacyOk = $privacy === true || $privacy === '1' || $privacy === 'on' || $privacy === 'true';

if ($nome === '' || $cognome === '' || $email === '' || !$privacyOk) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'error' => 'Compila tutti i campi obbligatori']);
  exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'error' => 'Email non valida']);
  exit;
}

$safeNome = htmlspecialchars($nome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeCognome = htmlspecialchars($cognome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$when = date('d/m/Y H:i');

$html = <<<HTML
  <h2>Nuova richiesta Report di Sostenibilità 2025</h2>
  <p><strong>Nome:</strong> {$safeNome}</p>
  <p><strong>Cognome:</strong> {$safeCognome}</p>
  <p><strong>Email:</strong> <a href="mailto:{$safeEmail}">{$safeEmail}</a></p>
  <p><strong>Privacy:</strong> accettata</p>
  <p><strong>Data:</strong> {$when}</p>
HTML;

$text = "Nuova richiesta Report di Sostenibilità 2025\n\n"
  . "Nome: {$nome}\n"
  . "Cognome: {$cognome}\n"
  . "Email: {$email}\n"
  . "Privacy: accettata\n"
  . "Data: {$when}\n";

$payload = [
  'from' => $mailFrom,
  'to' => [$mailTo],
  'reply_to' => $email,
  'subject' => $mailSubject,
  'html' => $html,
  'text' => $text,
];

$ch = curl_init('https://api.resend.com/emails');
curl_setopt_array($ch, [
  CURLOPT_POST => true,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_HTTPHEADER => [
    'Authorization: Bearer ' . $apiKey,
    'Content-Type: application/json',
  ],
  CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
  CURLOPT_TIMEOUT => 20,
]);

$responseBody = curl_exec($ch);
$curlErr = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($responseBody === false) {
  http_response_code(502);
  echo json_encode(['ok' => false, 'error' => 'Errore di connessione a Resend', 'detail' => $curlErr]);
  exit;
}

$decoded = json_decode($responseBody, true);

if ($status < 200 || $status >= 300) {
  http_response_code(502);
  $msg = is_array($decoded) ? ($decoded['message'] ?? $decoded['error'] ?? $responseBody) : $responseBody;
  echo json_encode(['ok' => false, 'error' => 'Invio email non riuscito', 'detail' => $msg]);
  exit;
}

echo json_encode([
  'ok' => true,
  'id' => is_array($decoded) ? ($decoded['id'] ?? null) : null,
]);
