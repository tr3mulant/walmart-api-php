<?php
// PROTOTYPE (hand-written layer, lib/ -> Walmart\). One client for all markets; the market is a header, not a namespace.
namespace Walmart;
use GuzzleHttp\{Client, HandlerStack, Middleware};
use Psr\Http\Message\RequestInterface;
class Walmart
{
    private const APIS = ['auth' => Auth\Api\AuthorizationApi::class, 'items' => Items\Api\ItemsApi::class,
        'inventory' => Inventory\Api\InventoryApi::class, 'feeds' => Feeds\Api\FeedsApi::class,
        'settings' => Settings\Api\SettingsApi::class, 'orders' => Orders\Api\OrdersApi::class];
    public function __construct(protected Configuration $config, protected ?HandlerStack $stack = null) {}
    public static function marketplace(Configuration $config, ?HandlerStack $stack = null): static { return new static($config, $stack); }
    public function __call(string $api, array $args): object
    {
        $cls = self::APIS[$api] ?? throw new \BadMethodCallException($api);
        $genConfig = substr($cls, 0, strpos($cls, '\\Api\\')) . '\\Configuration';   // Walmart\Items\Configuration
        $stack = $this->stack ?? HandlerStack::create();
        $stack->remove('walmart-auth');
        $stack->unshift(Middleware::mapRequest(fn(RequestInterface $r) => $r
            ->withHeader('WM_SEC.ACCESS_TOKEN', $this->config->accessToken)   // real: token fetch/refresh here
            ->withHeader('WM_MARKET', $this->config->country)
            ->withHeader('WM_QOS.CORRELATION_ID', bin2hex(random_bytes(8)))), 'walmart-auth');
        return new $cls(new Client(['handler' => $stack]), (new $genConfig())->setHost('https://marketplace.walmartapis.com'));
    }
}
