<?php

namespace App\Http\Controllers;

use App\Http\Resources\TestResource;

class TestController extends Controller
{
    /** Return a success response for authenticated Admin users only. */
    public function __invoke(): TestResource
    {
        return new TestResource(null);
    }
}
