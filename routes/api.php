<?php

use App\Http\Controllers\TicketRoutingController;
use Illuminate\Support\Facades\Route;

Route::post('/tickets/route', [TicketRoutingController::class, 'route']);
