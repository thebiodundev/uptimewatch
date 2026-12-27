<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'uptimewatch:create-admin';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the single initial administrator account for UptimeWatch';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error('An administrator account already exists. UptimeWatch supports only one administrator.');

            return self::FAILURE;
        }

        $this->info('UptimeWatch Administrator Setup');
        $this->line('This creates the single administrator account for this instance.');
        $this->newLine();

        $name = trim((string) $this->ask('Administrator name'));
        $email = Str::lower(trim((string) $this->ask('Administrator email')));
        $password = (string) $this->secret('Password (minimum 10 characters)');
        $passwordConfirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = DB::transaction(function () use ($name, $email, $password): ?User {
            if (User::query()->lockForUpdate()->exists()) {
                return null;
            }

            return User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);
        });

        if ($admin === null) {
            $this->error('An administrator account already exists. UptimeWatch supports only one administrator.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Administrator account created successfully.');
        $this->line("Name:  {$admin->name}");
        $this->line("Email: {$admin->email}");

        return self::SUCCESS;
    }
}
