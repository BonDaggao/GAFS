<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\Response;

class FrontendController extends Controller
{
    public function __invoke(): Response
    {
        $frontendIndex = public_path('ui/index.html');

        return is_file($frontendIndex)
            ? response()->file($frontendIndex)
            : response()->view('welcome');
    }
}
