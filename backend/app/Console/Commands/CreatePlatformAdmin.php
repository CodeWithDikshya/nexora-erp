<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** The first account on a new server. Everything else is created from the app. */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:create-admin';

    protected $description = 'Create a Super Admin account and a first plan';

    public function handle(): int
    {
        $data = [
            'name' => $this->ask('Name'),
            'email' => $this->ask('Email'),
            'password' => $this->secret('Password (at least 10 characters, with a letter and a number)'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($data) {
            (new User)->forceFill([...$data, 'is_platform_admin' => true])->save();
            if (SubscriptionPlan::count() === 0) {
                SubscriptionPlan::create(['name' => 'Standard', 'monthly_price' => 0]);
            }
        });
        $this->info('Super Admin created. Sign in and add your first organization.');

        return self::SUCCESS;
    }
}
