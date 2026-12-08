<?php

// @formatter:off
// phpcs:ignoreFile
/**
 * A helper file for your Eloquent Models
 * Copy the phpDocs from this file to the correct Model,
 * And remove them from this file, to prevent double declarations.
 *
 * @author Barry vd. Heuvel <barryvdh@gmail.com>
 */


namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|BaseModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseModel query()
 */
	class BaseModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|ParentModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ParentModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ParentModel query()
 */
	class ParentModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel query()
 */
	class PersonalAccessTokenModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_account in the talent_recruitment database: a candidate's Portal 2 login.
 *
 * Created and reset by HR in api-portal-recruitment (Generate / Extend); used here to log in.
 *
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidatePersonalAccessTokenModel> $tokens
 * @property-read int|null $tokens_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateAccountModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateAccountModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateAccountModel query()
 */
	class TrnCandidateAccountModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate in the talent_recruitment database, read-only here. api-portal-recruitment owns it.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel query()
 */
	class TrnCandidateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_password_reset in the talent_recruitment database: a forgot-password link. The candidate holds
 * "id|token"; only sha256(token) is stored. A link works once (used_at) and until expires_at.
 *
 * @property-read \App\Models\TrnCandidateAccountModel|null $account
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePasswordResetModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePasswordResetModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePasswordResetModel query()
 */
	class TrnCandidatePasswordResetModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_personal_access_token in the talent_recruitment database. The client holds "id|token";
 * only the SHA-256 of token is stored, so api-portal-recruitment can check it without sharing a key.
 *
 * @property-read \App\Models\TrnCandidateAccountModel|null $account
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePersonalAccessTokenModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePersonalAccessTokenModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePersonalAccessTokenModel query()
 */
	class TrnCandidatePersonalAccessTokenModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 */
	class User extends \Eloquent {}
}

