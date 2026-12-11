<?php
namespace Walmart;
// PROTOTYPE: stands in for the hand-written seller-connection Configuration (OAuth design ticket).
class Configuration { public function __construct(public string $accessToken, public string $country = 'us') {} }
