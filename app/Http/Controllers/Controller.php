<?php

namespace App\Http\Controllers;

use App\Models\Merchant;

abstract class Controller
{
    protected function merchant(): Merchant
    {
        return request()->attributes->get('merchant');
    }
}
