<?php require __DIR__.'/autoload.php';
// Feeds model through the shared (Items-bound) ObjectSerializer
$json = '{"feedId":"F1","feedStatus":"PROCESSED","itemDetails":{"itemIngestionStatus":[{"sku":"S1","ingestionStatus":"SUCCESS"}]}}';
$m = Walmart\ObjectSerializer::deserialize(json_decode($json), '\Walmart\Model\Feeds\PartnerFeedResponse');
var_dump(get_class($m), $m->getFeedStatus());
var_dump(Walmart\ObjectSerializer::sanitizeForSerialization($m));
