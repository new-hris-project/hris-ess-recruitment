<?php

// Keep in sync with api-hris/app/Models/PersonalAccessTokenDetailModel.php (api-hris has a constructor without attributes, to match its ParentModel)

namespace App\Models;

use App\Enums\Platform;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FCM device token of one login (access database ACCESS_DB_DATABASE, hr_access_api in full-api: personal_access_token_details, see docs/api/notification/README.md). */
class PersonalAccessTokenDetailModel extends ParentModel
{
	protected $fillable = ['personal_access_token_id', 'fcm_token', 'platform', 'last_seen_at'];

	protected $casts = [
		'platform' => Platform::class,
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_access . 'personal_access_token_details';
	}

	public function personalAccessToken(): BelongsTo
	{
		return $this->belongsTo(PersonalAccessTokenModel::class, 'personal_access_token_id');
	}
}
