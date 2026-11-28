<?php
declare(strict_types=1);

// Evita warning/notice PHP che corrompono il JSON verso il browser
if (function_exists('ini_set')) {
  @ini_set('display_errors', '0');
}
@error_reporting(E_ALL);
if (function_exists('ob_get_level')) {
  while (ob_get_level() > 0) {
    @ob_end_clean();
  }
}
ob_start();

function json_exit($status, $payload) {
  while (ob_get_level() > 0) {
    @ob_end_clean();
  }
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
  header('Cache-Control: no-store');
  echo json_encode($payload);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  header('Access-Control-Allow-Methods: POST, OPTIONS');
  header('Access-Control-Allow-Headers: Content-Type');
  http_response_code(204);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  json_exit(405, array('ok' => false, 'error' => 'Metodo non consentito'));
}

function wants_json_response() {
  $accept = isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '';
  $contentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : (isset($_SERVER['HTTP_CONTENT_TYPE']) ? $_SERVER['HTTP_CONTENT_TYPE'] : '');
  $xrw = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : '';
  if (stripos($accept, 'application/json') !== false) {
    return true;
  }
  if (stripos($contentType, 'application/json') !== false) {
    return true;
  }
  if (stripos($xrw, 'xmlhttprequest') !== false) {
    return true;
  }
  return false;
}

function form_exit($status, $payload) {
  if (wants_json_response()) {
    json_exit($status, $payload);
  }
  $target = '/';
  if (!empty($payload['ok'])) {
    $target = '/?inviato=1#report-title';
  } else {
    $err = isset($payload['error']) && is_string($payload['error']) ? $payload['error'] : 'Invio non riuscito';
    $target = '/?errore=' . rawurlencode($err) . '#report-title';
  }
  while (ob_get_level() > 0) {
    @ob_end_clean();
  }
  header('Location: ' . $target, true, 303);
  exit;
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
  form_exit(500, array('ok' => false, 'error' => 'Configurazione assente (config.php)'));
}

$config = require $configPath;
$apiKey = trim((string) (isset($config['resend_api_key']) ? $config['resend_api_key'] : ''));
$mailTo = trim((string) (isset($config['mail_to']) ? $config['mail_to'] : 'andrea@sinaxi.it'));
$mailFrom = trim((string) (isset($config['mail_from']) ? $config['mail_from'] : 'ESG Rigamonti <info@richiestainfo.com>'));
$mailSubject = trim((string) (isset($config['mail_subject']) ? $config['mail_subject'] : 'ESG Rigamonti - Richiesta Report di Sostenibilità 2025'));

if ($apiKey === '' || strpos($apiKey, 're_xxx') === 0) {
  form_exit(500, array('ok' => false, 'error' => 'RESEND_API_KEY non configurata'));
}

$raw = file_get_contents('php://input');
$data = array();
$contentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : (isset($_SERVER['HTTP_CONTENT_TYPE']) ? $_SERVER['HTTP_CONTENT_TYPE'] : '');

if (stripos($contentType, 'application/json') !== false) {
  $decodedInput = json_decode($raw ? $raw : '{}', true);
  $data = is_array($decodedInput) ? $decodedInput : array();
} else {
  $data = $_POST;
}

// Honeypot: se compilato è un bot
$honeypot = trim((string) (isset($data['website']) ? $data['website'] : ''));
if ($honeypot !== '') {
  form_exit(200, array('ok' => true, 'id' => null));
}

$nome = trim((string) (isset($data['nome']) ? $data['nome'] : ''));
$cognome = trim((string) (isset($data['cognome']) ? $data['cognome'] : ''));
$email = trim((string) (isset($data['email']) ? $data['email'] : ''));
$privacy = isset($data['privacy']) ? $data['privacy'] : false;
$privacyOk = ($privacy === true || $privacy === '1' || $privacy === 'on' || $privacy === 'true');

if ($nome === '' || $cognome === '' || $email === '' || !$privacyOk) {
  form_exit(422, array('ok' => false, 'error' => 'Compila tutti i campi obbligatori'));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  form_exit(422, array('ok' => false, 'error' => 'Email non valida'));
}

$safeNome = htmlspecialchars($nome, ENT_QUOTES, 'UTF-8');
$safeCognome = htmlspecialchars($cognome, ENT_QUOTES, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$when = date('d/m/Y H:i');

$html = '<h2>Nuova richiesta Report di Sostenibilità 2025</h2>'
  . '<p><strong>Nome:</strong> ' . $safeNome . '</p>'
  . '<p><strong>Cognome:</strong> ' . $safeCognome . '</p>'
  . '<p><strong>Email:</strong> <a href="mailto:' . $safeEmail . '">' . $safeEmail . '</a></p>'
  . '<p><strong>Privacy:</strong> accettata</p>'
  . '<p><strong>Data:</strong> ' . $when . '</p>';

$text = "Nuova richiesta Report di Sostenibilità 2025\n\n"
  . "Nome: {$nome}\n"
  . "Cognome: {$cognome}\n"
  . "Email: {$email}\n"
  . "Privacy: accettata\n"
  . "Data: {$when}\n";

$payload = array(
  'from' => $mailFrom,
  'to' => array($mailTo),
  'reply_to' => $email,
  'subject' => $mailSubject,
  'html' => $html,
  'text' => $text,
);

if (!function_exists('curl_init')) {
  form_exit(500, array('ok' => false, 'error' => 'cURL non disponibile sul server'));
}

$ch = curl_init('https://api.resend.com/emails');
curl_setopt_array($ch, array(
  CURLOPT_POST => true,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_HTTPHEADER => array(
    'Authorization: Bearer ' . $apiKey,
    'Content-Type: application/json',
  ),
  CURLOPT_POSTFIELDS => json_encode($payload),
  CURLOPT_TIMEOUT => 25,
  CURLOPT_CONNECTTIMEOUT => 10,
));

$responseBody = curl_exec($ch);
$curlErr = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($responseBody === false) {
  form_exit(502, array('ok' => false, 'error' => 'Errore di connessione a Resend: ' . $curlErr));
}

$decoded = json_decode($responseBody, true);

if ($status < 200 || $status >= 300) {
  $msg = 'Invio email non riuscito';
  if (is_array($decoded)) {
    if (isset($decoded['message']) && is_string($decoded['message'])) {
      $msg = $decoded['message'];
    } elseif (isset($decoded['error']) && is_string($decoded['error'])) {
      $msg = $decoded['error'];
    } elseif (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
      $msg = $decoded['error']['message'];
    }
  } elseif (is_string($responseBody) && $responseBody !== '') {
    $msg = $responseBody;
  }
  form_exit(502, array('ok' => false, 'error' => $msg));
}

$id = null;
if (is_array($decoded) && isset($decoded['id']) && is_string($decoded['id'])) {
  $id = $decoded['id'];
}

form_exit(200, array('ok' => true, 'id' => $id));
