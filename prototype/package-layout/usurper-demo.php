<?php require __DIR__.'/autoload.php';
// usurper's imports under the per-API layout
use Walmart\Walmart;
use Walmart\Configuration;
use Walmart\Feeds\Model\PartnerFeedResponse;
use Walmart\Feeds\Model\PartnerItemIngestionStatus;
use Walmart\Inventory\Model\FeedId;
use GuzzleHttp\{HandlerStack, Middleware, Psr7\Response, Handler\MockHandler};
$hist = [];
$stack = HandlerStack::create(new MockHandler([
    new Response(200, ['Content-Type' => 'application/json'], '{"sku":"S1","quantity":{"unit":"EACH","amount":3}}'),
    new Response(200, ['Content-Type' => 'application/json'], '{"feedId":"F1","feedStatus":"PROCESSED","itemDetails":{"itemIngestionStatus":[{"sku":"S1","ingestionStatus":"SUCCESS"}]}}'),
]));
$stack->push(Middleware::history($hist));
$wm = Walmart::marketplace(new Configuration('TOKEN', 'ca'), $stack);
$inv = $wm->inventory()->getInventory('S1');
echo get_class($inv), ' amount=', $inv->getQuantity()->getAmount(), "\n";
$fs = $wm->feeds()->getFeedItemStatus('F1');
echo get_class($fs), ' status=', $fs->getFeedStatus(), ' ', $fs->getItemDetails()->getItemIngestionStatus()[0]->getIngestionStatus(), "\n";
foreach ($hist as $h) { $r = $h['request']; echo $r->getMethod(), ' ', $r->getUri(), ' market=', $r->getHeaderLine('WM_MARKET'), ' token=', $r->getHeaderLine('WM_SEC.ACCESS_TOKEN'), "\n"; }
var_dump(PartnerItemIngestionStatus::class, FeedId::class);
