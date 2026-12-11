<?php
// Minimal, idempotent pre-processing of a fresh Walmart registry spec for openapi-generator 7.x.
// usage: php prep.php <in.json> <out.json> <us|ca>
[, $in, $out, $country] = $argv;
// Decode to arrays but keep empty JSON objects as stdClass, so `{}` doesn't round-trip to `[]`.
$arr = function ($v) use (&$arr) { return is_object($v) ? ((array) $v ? array_map($arr, (array) $v) : $v) : (is_array($v) ? array_map($arr, $v) : $v); };
$spec = $arr(json_decode(file_get_contents($in), flags: JSON_THROW_ON_ERROR));

// Headers the SDK sets itself (auth/signing/tracing middleware), never per-call args.
// Content-Type also collides with the generator's own $contentType arg (PHP fatal: redefinition of parameter).
const DROP_HEADERS = ['WM_SEC.ACCESS_TOKEN', 'WM_SEC.AUTH_SIGNATURE', 'WM_SEC.TIMESTAMP', 'WM_CONSUMER.ID',
    'WM_QOS.CORRELATION_ID', 'WM_SVC.NAME', 'WM_CONSUMER.CHANNEL.TYPE', 'WM_SANDBOX', 'Authorization', 'Content-Type'];
const VERBS = ['get', 'put', 'post', 'delete', 'patch'];

$resolve = fn(array $p) => isset($p['$ref']) ? $spec['components']['parameters'][basename($p['$ref'])] : $p;
$keep = fn(array $p) => !(($r = $resolve($p))['in'] === 'header' && in_array($r['name'], DROP_HEADERS, true));

// Spec bugs, fixed generically: object schemas with a non-object default (US Auth Scopes),
// arrays with properties but no items (CA Inventory LagTimeDTOMWH.payload).
$fix = function (&$s) use (&$fix) {
    if (!is_array($s)) return;
    if (($s['type'] ?? null) === 'object' && isset($s['default']) && !is_array($s['default'])) unset($s['default']);
    if (($s['type'] ?? null) === 'array' && !isset($s['items'])) {
        $s['items'] = isset($s['properties']) ? ['type' => 'object', 'properties' => $s['properties']] : ['type' => 'object'];
        unset($s['properties']);
    }
    foreach ($s as &$v) $fix($v);
};
$fix($spec['components']);
$fix($spec['paths']);

// Component schemas keyed by canonical JSON, to swap identical inline body schemas for $refs.
$canon = function ($v) use (&$canon) { if (!is_array($v)) return $v; if (!array_is_list($v)) ksort($v); return array_map($canon, $v); };
$byShape = [];
foreach ($spec['components']['schemas'] ?? [] as $name => $s) $byShape[json_encode($canon($s))] ??= $name;
$toRef = fn(array $s) => isset($byShape[$k = json_encode($canon($s))]) ? ['$ref' => "#/components/schemas/{$byShape[$k]}"] : $s;

foreach ($spec['paths'] as $path => &$item) {
    if (isset($item['parameters'])) $item['parameters'] = array_values(array_filter($item['parameters'], $keep));
    foreach (VERBS as $verb) {
        if (!isset($item[$verb])) continue;
        $op = &$item[$verb];
        $op['parameters'] = array_values(array_filter($op['parameters'] ?? [], $keep));
        if (!$op['parameters']) unset($op['parameters']);
        unset($op['security']);
        // JSON only (Global APIs are JSON only; XML support dropped): drop application/xml where JSON is declared.
        if (isset($op['requestBody']['content']['application/json'])) unset($op['requestBody']['content']['application/xml']);
        foreach ($op['responses'] ?? [] as $code => $r) if (isset($r['content']['application/json'])) unset($op['responses'][$code]['content']['application/xml']);
        foreach ($op['requestBody']['content'] ?? [] as $ct => $m) {
            if (is_array($m['schema'] ?? null)) $op['requestBody']['content'][$ct]['schema'] = $toRef($m['schema']);
        }
        foreach ($op['responses'] ?? [] as $code => $r) foreach ((is_array($r) ? $r['content'] ?? [] : []) as $ct => $m) {
            if (is_array($m) && is_array($m['schema'] ?? null)) $op['responses'][$code]['content'][$ct]['schema'] = $toRef($m['schema']);
        }
        unset($op);
    }
}
unset($item);

// Same swap at any depth (nested inline copies of components), skipping examples and each component's own root.
$dedupe = function (&$n, bool $root = false) use (&$dedupe, $toRef) {
    if (!is_array($n)) return;
    if (!$root && is_string($n['type'] ?? null) && ($n = $toRef($n)) && isset($n['$ref'])) return;
    foreach ($n as $k => &$v) if ($k !== 'example' && $k !== 'examples') $dedupe($v);
};
$dedupe($spec['paths']);
foreach ($spec['components']['schemas'] ?? [] as $name => $_) $dedupe($spec['components']['schemas'][$name], true);

// Spec bug: US Inventory bulk feed has no operationId (the SDK's name for it: updateBulkInventory).
if ($country === 'us' && ($spec['paths']['/v3/feeds']['post']['tags'][0] ?? '') === 'Inventory') {
    $spec['paths']['/v3/feeds']['post']['operationId'] ??= 'updateBulkInventory';
}

// One auth model: US token via Configuration apiKey; token endpoint uses basic; CA declares none (signing is middleware).
unset($spec['security']);
$spec['components']['securitySchemes'] = new stdClass();
if ($country === 'us') {
    $spec['components']['securitySchemes'] = ['accessToken' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'WM_SEC.ACCESS_TOKEN']];
    $spec['security'] = [['accessToken' => []]];
    if (isset($spec['paths']['/v3/token']['post'])) {
        $spec['components']['securitySchemes']['basicAuth'] = ['type' => 'http', 'scheme' => 'basic'];
        $spec['paths']['/v3/token']['post']['security'] = [['basicAuth' => []]];
    }
}

file_put_contents($out, json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
