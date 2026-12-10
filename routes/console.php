<?php

use Illuminate\Support\Facades\Schedule;

// Filet de sécurité : relit le statut des opérations MoMo restées en attente (callback perdu, file bloquée…)
Schedule::command('momo:poll-pending')->everyMinute()->withoutOverlapping();

// Dépôts automatiques mensuels sur les épargnes
Schedule::command('savings:auto-deposits')->dailyAt('08:00')->timezone('Africa/Douala')->withoutOverlapping();
