<?php

use Illuminate\Support\Facades\Route;

// Staff-only application (the public booking engine is version 2): everything lives under /admin.
Route::redirect('/', '/admin');
