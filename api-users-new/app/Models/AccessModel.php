<?php

namespace App\Models;

/**
 * Base for the user access tables. They live in their own database (ACCESS_DB_DATABASE, default hr_access),
 * reached through the "access" connection in config/database.php.
 */
class AccessModel extends ParentModel
{
    protected $connection = 'access';

    // ParentModel's constructor takes no attributes, which would make create([...]) and new Model([...]) drop them
    public function __construct(array $attributes = [])
    {
        parent::__construct();
        $this->fill($attributes);
    }
}
