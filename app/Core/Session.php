<?php
namespace App\Core;
class Session{
    public static function start(){ if(session_status()===PHP_SESSION_NONE){ session_start(); } }
    public static function set($k,$v){ $_SESSION[$k]=$v; }
    public static function get($k,$d=null){ return $_SESSION[$k]??$d; }
    public static function has($k){ return isset($_SESSION[$k]); }
    public static function remove($k){ unset($_SESSION[$k]); }
    public static function destroy(){ $_SESSION=[]; if(session_status()===PHP_SESSION_ACTIVE){ session_destroy(); } }
}
