<?php
namespace App\Config;
class App {
    public static function env($key,$default=null){
        return $_ENV[$key] ?? $default;
    }
    public static function baseUrl(){
        return self::env('APP_URL','/');
    }
}
