<?php
namespace App\Middleware;
use App\Core\Session;
class AuthMiddleware{
    public static function check(){
        Session::start();
        if(!Session::has('user')){
            header('Location: login.php');
            exit;
        }
    }
}
