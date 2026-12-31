<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/frontend/taban-home/index.html');
require base_path('routes/admin.php');
require base_path('routes/patient.php');
