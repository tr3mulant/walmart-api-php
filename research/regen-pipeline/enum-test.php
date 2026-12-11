<?php
// usage: php enum-test.php <nsPrefix> <srcDir> <ObjectSerializerFQCN> <ResponseFQCN> [status]
// Deserializes an order with one line status into the generated response model; reports whether it throws.
[, $prefix, $dir, $ser, $cls] = $argv; $status = $argv[5] ?? 'SomethingNew';
if (is_file($dir . '/../vendor/autoload.php')) require $dir . '/../vendor/autoload.php';
spl_autoload_register(function ($c) use ($prefix, $dir) {
    if (str_starts_with($c, $prefix)) { $f = $dir . '/' . str_replace('\\', '/', substr($c, strlen($prefix))) . '.php'; if (is_file($f)) require $f; }
});
$json = json_decode('{"purchaseOrderId":"1","customerOrderId":"2","orderLines":{"orderLine":[{"lineNumber":"1","item":{"productName":"x","sku":"s"},"orderLineStatuses":{"orderLineStatus":[{"status":"' . $status . '","statusQuantity":{"unitOfMeasurement":"EACH","amount":"1"}}]}}]}}');
try {
    $o = $ser::deserialize($json, $cls);
    $line = $o->getOrderLines()->getOrderLine()[0];
    echo "OK status=", var_export($line->getOrderLineStatuses()->getOrderLineStatus()[0]->getStatus(), true), " lineClass=", get_class($line), "\n";
} catch (\Throwable $e) { echo "THROWS ", get_class($e), ': ', substr($e->getMessage(), 0, 160), "\n"; }
