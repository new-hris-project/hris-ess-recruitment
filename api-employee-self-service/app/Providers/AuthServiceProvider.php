<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;

use App\Models\Candidate;
use App\Models\TalentInterview;
use App\Models\TalentMcu;
use App\Models\TalentOffering;
use App\Models\TalentPool;
use App\Models\TalentPosting;
use App\Models\TalentPsikotest;
use App\Models\TalentRequest;
use App\Models\TalentScreening;
use App\Models\TalentSelection;
use App\Models\TalentWelcome;
use App\Models\User;

use App\Models\Trainee;
use App\Models\TraineeInterview;
use App\Models\TraineeMcu;
use App\Models\TraineePosting;
use App\Models\TraineePsikotest;
use App\Models\TraineeRequest;
use App\Models\TraineeScreening;
use App\Models\TraineeSelection;
use App\Models\TraineeWelcome;

use App\Policies\CandidatePolicy;
use App\Policies\TalentInterviewPolicy;
use App\Policies\TalentMcuPolicy;
use App\Policies\TalentOfferingPolicy;
use App\Policies\TalentPoolPolicy;
use App\Policies\TalentPostingPolicy;
use App\Policies\TalentPsikotestPolicy;
use App\Policies\TalentRequestPolicy;
use App\Policies\TalentScreeningPolicy;
use App\Policies\TalentSelectionPolicy;
use App\Policies\TalentWelcomePolicy;
use App\Policies\UserPolicy;

use App\Policies\TraineePolicy;
use App\Policies\TraineeInterviewPolicy;
use App\Policies\TraineeMcuPolicy;
use App\Policies\TraineePostingPolicy;
use App\Policies\TraineePsikotestPolicy;
use App\Policies\TraineeRequestPolicy;
use App\Policies\TraineeScreeningPolicy;
use App\Policies\TraineeSelectionPolicy;
use App\Policies\TraineeWelcomePolicy;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
		User::class => UserPolicy::class,
		TalentRequest::class => TalentRequestPolicy::class,
		TalentSelection::class => TalentSelectionPolicy::class,
		TalentScreening::class => TalentScreeningPolicy::class,
		TalentInterview::class => TalentInterviewPolicy::class,
		TalentPsikotest::class => TalentPsikotestPolicy::class,
		TalentOffering::class => TalentOfferingPolicy::class,
		TalentMcu::class => TalentMcuPolicy::class,
		TalentWelcome::class => TalentWelcomePolicy::class,
		Candidate::class => CandidatePolicy::class,
		TalentPool::class => TalentPoolPolicy::class,
		TalentPosting::class => TalentPostingPolicy::class,

		TraineeRequest::class => TraineeRequestPolicy::class,
		TraineeSelection::class => TraineeSelectionPolicy::class,
		TraineeScreening::class => TraineeScreeningPolicy::class,
		TraineeInterview::class => TraineeInterviewPolicy::class,
		TraineePsikotest::class => TraineePsikotestPolicy::class,
		TraineeMcu::class => TraineeMcuPolicy::class,
		TraineeWelcome::class => TraineeWelcomePolicy::class,
		Trainee::class => TraineePolicy::class,
		TraineePosting::class => TraineePostingPolicy::class,
		// Add other models and policies here
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
		$this->registerPolicies();
        //
    }
}
