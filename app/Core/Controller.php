<?php
namespace App\Core;
class Controller{
    protected function view($view,$data=[]){
        extract($data);
        require dirname(__DIR__)."/Views/$view.php";
    }
    protected function redirect($url){
        header("Location: ".$url);
        exit;
    }
}
