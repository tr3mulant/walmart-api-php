<?php require '/home/tr3mulant/irongateenterprises/walmart-api-php/vendor/autoload.php';
spl_autoload_register(fn($c)=>str_starts_with($c,'Walmart\\') && is_file($f=__DIR__.'/src/'.str_replace('\\','/',substr($c,8)).'.php') && require $f, prepend: true);
spl_autoload_register(fn($c)=>str_starts_with($c,'Walmart\\') && is_file($f=__DIR__.'/lib/'.str_replace('\\','/',substr($c,8)).'.php') && require $f, prepend: true);
