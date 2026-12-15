<?php

namespace AppModules\RecruitPlus;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Recruitment additions: the Reports page, the public careers pages, and bringing in candidates from job
 * boards (an export sheet and / or resume files). Built on the Recruitment code in app/ (CandidateIntake, Pipeline).
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('recruitplus', __DIR__ . '/views');
    }
}
