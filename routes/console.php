<?php

declare(strict_types=1);

use App\Modules\Identity\Models\LoginCode;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [LoginCode::class]])->daily();
