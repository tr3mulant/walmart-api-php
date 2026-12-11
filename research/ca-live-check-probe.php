<?php
// Live CA check (walmart-api-php #14). Read-only GETs. Prints status + redacted response SHAPE only:
// leaves become their type; keys matching /date|time/ keep their value (to settle epoch vs ISO).
// Env: CA_CONSUMER_ID, CA_PRIVATE_KEY (base64 PKCS8 DER), CA_CHANNEL_TYPE, CA_SKU, [CA_FEED_ID (MP_ITEM_INTL)], [PO]
//      CLIENT_ID, CLIENT_SECRET: US keys, tried against WM_MARKET ca (Global)
const HOST = 'https://marketplace.walmartapis.com';

function env(string $k, bool $req = true): ?string {
    $v = getenv($k);
    if (($v === false || $v === '') && $req) { fwrite(STDERR, "missing env $k\n"); exit(1); }
    return $v === false || $v === '' ? null : $v;
}
function uuid(): string { $b = random_bytes(16); $b[6] = chr(ord($b[6]) & 0x0f | 0x40); $b[8] = chr(ord($b[8]) & 0x3f | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); }

function call(string $label, string $method, string $path, array $headers, ?string $body = null): ?array {
    $ctx = stream_context_create(['http' => [
        'method' => $method, 'ignore_errors' => true, 'content' => $body,
        'header' => implode("\r\n", array_map(fn($k, $v) => "$k: $v", array_keys($headers), $headers)),
    ]]);
    $raw = @file_get_contents(HOST . $path, false, $ctx);
    $status = $http_response_header[0] ?? 'no response';
    $ctype = '';
    foreach ($http_response_header ?? [] as $h) if (stripos($h, 'content-type:') === 0) $ctype = trim(substr($h, 13));
    $sent = array_map(fn($k) => in_array($k, ['Authorization', 'WM_SEC.ACCESS_TOKEN', 'WM_SEC.AUTH_SIGNATURE', 'WM_CONSUMER.ID']) ? "$k: <redacted>" : "$k: {$headers[$k]}", array_keys($headers));
    echo "\n### $label\n$method $path\nsent: " . implode(' | ', $sent) . "\n$status\ncontent-type: $ctype\n";
    $json = json_decode((string) $raw, true);
    if (is_array($json)) { echo "body shape:\n" . json_encode(shape($json), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"; return $json; }
    // Non-JSON (XML or error text): print element/tag names only.
    preg_match_all('/<\/?([A-Za-z0-9_:]+)/', (string) $raw, $m);
    if (strlen((string) $raw) < 200 && !str_contains((string) $raw, "<")) { echo "body: $raw\n"; return null; }
    echo "non-JSON body (" . strlen((string) $raw) . " bytes), tags: " . implode(',', array_slice(array_unique($m[1]), 0, 40)) . "\n";
    return null;
}

function shape(mixed $v, string $key = ''): mixed {
    if (is_array($v)) {
        if (array_is_list($v)) return $v === [] ? [] : ['count' => count($v), 'first' => shape($v[0])];
        $o = [];
        foreach ($v as $k => $x) $o[$k] = shape($x, (string) $k);
        return $o;
    }
    // date/time values and error fields are kept (review before posting: descriptions may echo a SKU); everything else is reduced to its type.
    // Error fields kept too; review before posting, a description may echo a SKU.
    if (preg_match('/date|time|^(code|category|severity|field|description|info|error|error_description)$/i', $key)) return [gettype($v) => $v];
    return gettype($v);
}

// `php ca-probe.php token` = connection test: Global token call only, then stop.
$tokenOnly = ($argv[1] ?? '') === 'token';
$sku = $tokenOnly ? '' : env('CA_SKU');

// --- Q1a: legacy /v3/ca signature auth still works?
if (!$tokenOnly) {
$consumer = env('CA_CONSUMER_ID');
$pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split(env('CA_PRIVATE_KEY'), 64, "\n") . "-----END PRIVATE KEY-----\n";
$path = '/v3/ca/items/' . rawurlencode($sku);
$ts = (string) (int) (microtime(true) * 1000);
openssl_sign("$consumer\n" . HOST . "$path\nGET\n$ts\n", $sig, $pem, OPENSSL_ALGO_SHA256) or exit("bad CA_PRIVATE_KEY\n");
call('Q1a legacy CA getItem (signature)', 'GET', $path, [
    'WM_SVC.NAME' => 'Walmart Marketplace', 'WM_QOS.CORRELATION_ID' => uuid(), 'WM_SEC.TIMESTAMP' => $ts,
    'WM_SEC.AUTH_SIGNATURE' => base64_encode($sig), 'WM_CONSUMER.ID' => $consumer,
    'WM_CONSUMER.CHANNEL.TYPE' => env('CA_CHANNEL_TYPE'), 'Accept' => 'application/xml',
]);
}

// --- Q1b: Global token with WM_MARKET: ca
$tok = call('Q1b Global token (client_credentials, WM_MARKET ca)', 'POST', '/v3/token', [
    'Authorization' => 'Basic ' . base64_encode(env('CLIENT_ID') . ':' . env('CLIENT_SECRET')),
    'WM_SVC.NAME' => 'Walmart Marketplace', 'WM_QOS.CORRELATION_ID' => uuid(),
    'Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded',
    'WM_MARKET' => env('TOKEN_MARKET', false) ?? 'ca',
], 'grant_type=client_credentials');
$token = $tok['access_token'] ?? null;
if (!$token) exit("\nno access_token; stopping before Global business calls\n");
if ($tokenOnly) exit("\ntoken OK (expires_in " . ($tok['expires_in'] ?? '?') . ")\n");

// --- Q1c/Q2/Q3: Global business calls, token only, no signature
$g = fn() => [
    'WM_SEC.ACCESS_TOKEN' => $token, 'WM_SVC.NAME' => 'Walmart Marketplace', 'WM_QOS.CORRELATION_ID' => uuid(),
    'WM_MARKET' => 'ca', 'WM_GLOBAL_VERSION' => '3.1', 'Accept' => 'application/json',
];
call('Q2 getAnItem', 'GET', '/v3/items/' . rawurlencode($sku), $g());
call('Q2 getAllItems', 'GET', '/v3/items?limit=2', $g());
call('Q2 getInventory', 'GET', '/v3/inventory?sku=' . rawurlencode($sku), $g());
if ($feed = env('CA_FEED_ID', false)) call('Q2 getFeedItemStatus', 'GET', '/v3/feeds/' . rawurlencode($feed) . '?includeDetails=true&limit=2', $g());
$orders = call('Q3 getAllOrders', 'GET', '/v3/orders?limit=1', $g());
$po = env('PO', false) ?? ($orders['list']['elements']['order'][0]['purchaseOrderId'] ?? null);
if ($po) call('Q3 getAnOrder', 'GET', '/v3/orders/' . rawurlencode((string) $po), $g());
else echo "\nQ3 getAnOrder skipped: no PO env and none found in getAllOrders\n";
