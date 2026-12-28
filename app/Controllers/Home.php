<?php

namespace App\Controllers;

class Home extends BaseController
{
    public function index()
    {
        if ($this->auth->currentUser() !== null) {
            return redirect()->to('/beranda');
        }

        return redirect()->to('/login');
    }
}
