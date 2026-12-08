<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username', 100)->index('searching_users_username');
            $table->string('notification_id')->nullable()->index('searching_users_notif');
            $table->string('password')->default('$2y$10$u36kW7vsYrEC4VS.R0pQC.2nmnu..5rhXpvMzQkV3ZfYLGKESTiUa')->comment('DefPass is password');
            $table->rememberToken()->index('searching_users_token');
            $table->boolean('active')->unsigned()->default(true);
            $table->string('last_login', 0)->nullable();
            $table->string('last_login_ip', 50)->nullable();
            $table->string('last_changed_password', 0)->nullable();
            $table->string('last_changed_password_ip', 50)->nullable();
            $table->string('created_by', 10)->nullable();
            $table->string('updated_by', 10)->nullable();
            $table->timestamps();

            $table->unique(['username'], 'unique_user_username');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('users');
    }
};
