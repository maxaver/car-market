<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Response;

class IndexController extends Controller
{
    public function show(Request $request): Response
    {
        return inertia('Welcome', [$request->user()]);
    }
}
