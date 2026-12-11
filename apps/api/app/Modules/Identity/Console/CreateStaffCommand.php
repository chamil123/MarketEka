<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\I18n\Locale;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a staff account from the server's command line: how the first super administrator is
 * made. Later accounts are made by an administrator in the back office. The password is typed in
 * by the person, never passed as an argument (it would stay in the shell history), and never
 * sent by chat or SMS (BR11). TOTP is set up at the first sign-in.
 */
final class CreateStaffCommand extends Command
{
    protected $signature = 'staff:create
        {email : Work email address; the sign-in name}
        {--name= : Full name}
        {--role=* : One or more of: moderator, support, content_manager, administrator, super_administrator}
        {--locale=en : Back-office language: en, si or ta}';

    protected $description = 'Create a back-office staff account';

    public function handle(StaffAccounts $accounts): int
    {
        $roles = [];
        foreach ((array) $this->option('role') as $key) {
            $role = StaffRole::tryFrom((string) $key);
            if ($role === null) {
                $this->components->error("Unknown role [{$key}].");

                return self::INVALID;
            }
            $roles[] = $role;
        }
        if ($roles === []) {
            $this->components->error('Give at least one --role.');

            return self::INVALID;
        }

        $locale = Locale::tryFrom((string) $this->option('locale'));
        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $email = trim((string) $this->argument('email'));
        $password = (string) $this->secret('Password (at least 12 characters)');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => (string) $this->secret('Password again')],
            ['name' => ['required', 'max:120'], 'email' => ['required', 'email', 'max:190'], 'password' => ['required', 'confirmed', Password::min(12)]],
        );
        if ($locale === null || $validator->fails()) {
            foreach ($locale === null ? ['The locale must be en, si or ta.'] : $validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::INVALID;
        }

        try {
            $member = $accounts->create($name, $email, $password, $roles, $locale);
        } catch (DomainException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Created staff account #{$member->id} for {$member->email}. TOTP is set up at the first sign-in.");

        return self::SUCCESS;
    }
}
