---
title: Custom Password Rules
---

# Custom Password Rules

For checks outside the shipped policy, write a normal Laravel rule:

```php
namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoCompanyName implements ValidationRule
{
    public function validate( string $attribute, mixed $value, Closure $fail ): void
    {
        $companyName = config('app.name');

        if ( stripos( $value, $companyName ) !== false ) {
            $fail( "The password may not contain the company name." );
        }
    }
}
```

Drop it alongside the package's rules:

```php
'password' => [
    'required',
    'confirmed',
    new PasswordPolicy,
    new \App\Rules\NoCompanyName,
],
```

## Adding to the composite

The package's rules use Laravel's older `passes()` / `message()` contract. To add a check to `PasswordPolicy`, subclass it:

```php
namespace App\Rules;

use ArtisanPackUI\SecurityAuth\Rules\PasswordPolicy as BasePolicy;

class CompanyPasswordPolicy extends BasePolicy
{
    public function passes( $attribute, mixed $value ): bool
    {
        if ( ! parent::passes( $attribute, $value ) ) {
            return false;
        }

        if ( false !== stripos( (string) $value, config('app.name') ) ) {
            $this->errors[] = 'The password may not contain the company name.';

            return false;
        }

        return true;
    }
}
```

```php
$request->validate(['password' => ['required', new CompanyPasswordPolicy]]);
```

## Extending complexity checks

`PasswordComplexity` reads its thresholds from config. To add a *new* dimension (e.g. "must contain a vowel"), subclass it:

```php
namespace App\Rules;

use ArtisanPackUI\SecurityAuth\Rules\PasswordComplexity as BaseComplexity;

class StrictPasswordComplexity extends BaseComplexity
{
    public function passes( $attribute, $value ): bool
    {
        parent::passes( $attribute, $value );

        if ( is_string( $value ) && ! preg_match( '/[aeiou]/i', $value ) ) {
            $this->errors[] = 'The password must contain at least one vowel.';
        }

        return [] === $this->errors;
    }
}
```
