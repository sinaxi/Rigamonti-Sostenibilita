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
  echo json_encode(array('ok' => false, 'error' => 'Metodo non consentito'));
  exit;
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
  http_response_code(500);
  echo json_encode(array('ok' => false, 'error' => 'Configurazione assente (config.php)'));
  exit;
}

$config = require $configPath;
$apiKey = trim((string) (isset($config['resend_api_key']) ? $config['resend_api_key'] : ''));
$mailTo = trim((string) (isset($config['mail_to']) ? $config['mail_to'] : 'andrea@sinaxi.it'));
$mailFrom = trim((string) (isset($config['mail_from']) ? $config['mail_from'] : 'ESG Rigamonti <info@richiestainfo.com>'));
$mailSubject = trim((string) (isset($config['mail_subject']) ? $config['mail_subject'] : 'ESG Rigamonti - Richiesta Report di Sostenibilità 2025'));

if ($apiKey === '' || strpos($apiKey, 're_xxx') === 0) {
  http_response_code(500);
  echo json_encode(array('ok' => false, 'error' => 'RESEND_API_KEY non configurata'));
  exit;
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

$nome = trim((string) (isset($data['nome']) ? $data['nome'] : ''));
$cognome = trim((string) (isset($data['cognome']) ? $data['cognome'] : ''));
$email = trim((string) (isset($data['email']) ? $data['email'] : ''));
$privacy = isset($data['privacy']) ? $data['privacy'] : false;
$privacyOk = ($privacy === true || $privacy === '1' || $privacy === 'on' || $privacy === 'true');

if ($nome === '' || $cognome === '' || $email === '' || !$privacyOk) {
  http_response_code(422);
  echo json_encode(array('ok' => false, 'error' => 'Compila tutti i campi obbligatori'));
  exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  echo json_encode(array('ok' => false, 'error' => 'Email non valida'));
  exit;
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
  http_response_code(500);
  echo json_encode(array('ok' => false, 'error' => 'cURL non disponibile sul server'));
  exit;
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
  CURLOPT_TIMEOUT => 20,
));

$responseBody = curl_exec($ch);
$curlErr = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($responseBody === false) {
  http_response_code(502);
  echo json_encode(array('ok' => false, 'error' => 'Errore di connessione a Resend', 'detail' => $curlErr));
  exit;
}

$decoded = json_decode($responseBody, true);

if ($status < 200 || $status >= 300) {
  http_response_code(502);
  $msg = $responseBody;
  if (is_array($decoded)) {
    if (isset($decoded['message'])) {
      $msg = $decoded['message'];
    } elseif (isset($decoded['error'])) {
      $msg = is_string($decoded['error']) ? $decoded['error'] : json_encode($decoded['error']);
    }
  }
  echo json_encode(array('ok' => false, 'error' => 'Invio email non riuscito', 'detail' => $msg));
  exit;
}

echo json_encode(array(
  'ok' => true,
  'id' => (is_array($decoded) && isset($decoded['id'])) ? $decoded['id'] : null,
));
