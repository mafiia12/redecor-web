<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Long passphrases beat complicated rules. This only refuses the words an attacker tries first. */
class UncommonPassword implements DataAwareRule, ValidationRule
{
    private const COMMON = ['password', '123456789', 'qwerty', 'redecor', 'admin', 'letmein', 'welcome'];

    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $low = mb_strtolower((string) $value);
        if (! preg_match('/[^\p{L}]/u', $low)) {
            $fail(__('admin.password_mixed'));
        }
        // The panel nests its fields, so the address is looked for next to the password.
        $email = data_get($this->data, str_contains($attribute, '.') ? substr($attribute, 0, strrpos($attribute, '.')).'.email' : 'email') ?? auth()->user()?->email ?? '';
        $local = mb_strtolower(strstr((string) $email, '@', true) ?: '');
        foreach (array_filter([...self::COMMON, mb_strlen($local) >= 4 ? $local : null]) as $word) {
            if (str_contains($low, $word)) {
                $fail(__('admin.password_common'));

                return;
            }
        }
    }
}
