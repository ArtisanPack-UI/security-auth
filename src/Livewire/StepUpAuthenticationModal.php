<?php

/**
 * StepUpAuthenticationModal Livewire component.
 *
 * @package    ArtisanPack_UI
 * @subpackage SecurityAuth
 *
 * @author     Jacob Martella <support@artisanpackui.dev>
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\SecurityAuth\Livewire;

use ArtisanPackUI\SecurityAuth\Http\Middleware\StepUpAuthentication;
use ArtisanPackUI\SecurityAuth\TwoFactor\TwoFactorManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class StepUpAuthenticationModal extends Component
{
    public bool $show = false;

    public string $method = 'password';

    public string $password = '';

    public string $code = '';

    public array $availableMethods = [];

    public ?string $redirectUrl = null;

    public ?string $error = null;

    public bool $codeSent = false;

    public function mount(): void
    {
        $this->loadAvailableMethods();
    }

    #[On( 'step-up-required' )]
    #[On( 'open-step-up' )]
    public function openModal( ?string $redirectUrl = null ): void
    {
        $this->redirectUrl = $this->safeRedirect( $redirectUrl ?? session( 'step_up_intended_url' ) );
        $this->loadAvailableMethods();
        $this->reset( ['password', 'code', 'error', 'codeSent'] );
        $this->show = true;
    }

    public function closeModal(): void
    {
        $this->show = false;
        $this->reset( ['password', 'code', 'error', 'codeSent'] );
    }

    public function loadAvailableMethods(): void
    {
        $user = Auth::user();

        if ( ! $user ) {
            return;
        }

        $this->availableMethods = ['password'];

        if ( $this->canUseTwoFactor( $user ) ) {
            $this->availableMethods[] = '2fa';
        }

        if ( method_exists( $user, 'hasWebAuthnCredentials' ) && $user->hasWebAuthnCredentials() ) {
            $this->availableMethods[] = 'webauthn';
        }

        if ( method_exists( $user, 'hasPlatformAuthenticators' ) && $user->hasPlatformAuthenticators() ) {
            $this->availableMethods[] = 'biometric';
        }

        // Default to first available method
        if ( ! in_array( $this->method, $this->availableMethods ) ) {
            $this->method = $this->availableMethods[0] ?? 'password';
        }
    }

    public function verifyPassword(): void
    {
        $this->validate( [
            'password' => 'required|string',
        ] );

        $user = Auth::user();

        if ( ! $user ) {
            $this->error = 'You must be logged in.';

            return;
        }

        if ( $this->tooManyTries( $user ) ) {
            $this->password = '';

            return;
        }

        if ( ! Hash::check( $this->password, (string) $user->getAuthPassword() ) ) {
            $this->error    = 'Invalid password.';
            $this->password = '';

            return;
        }

        $this->completeStepUp();
    }

    /**
     * Send a code through the default two-factor provider.
     *
     * @since 1.0.2
     */
    public function sendCode(): void
    {
        $user = Auth::user();

        if ( ! $user || ! $this->sendsCodes() || ! $this->canUseTwoFactor( $user ) ) {
            return;
        }

        try {
            app( TwoFactorManager::class )->provider()->generateChallenge( $user );

            $this->error    = null;
            $this->codeSent = true;
        } catch ( Throwable $e ) {
            Log::warning( 'A step-up code could not be sent', ['error' => $e->getMessage()] );

            $this->error = __( 'We couldn’t send a code. Please try again later.' );
        }
    }

    /**
     * Whether codes come from the two-factor provider, and not from the app's
     * own `validateTwoFactorCode()` method on the user model.
     *
     * @since 1.0.2
     */
    public function sendsCodes(): bool
    {
        $user = Auth::user();

        return null !== $user && ! method_exists( $user, 'validateTwoFactorCode' );
    }

    public function verify2fa(): void
    {
        $this->validate( [
            'code' => 'required|string|max:64',
        ] );

        $user = Auth::user();

        if ( ! $user ) {
            $this->error = 'You must be logged in.';

            return;
        }

        if ( ! $this->canUseTwoFactor( $user ) ) {
            $this->error = 'Two-factor authentication is not configured.';
            $this->code  = '';

            return;
        }

        if ( $this->tooManyTries( $user ) ) {
            $this->code = '';

            return;
        }

        $code  = trim( $this->code );
        $valid = $this->sendsCodes()
            ? app( TwoFactorManager::class )->provider()->verify( $user, $code )
            : $user->validateTwoFactorCode( $code );

        if ( ! $valid ) {
            $this->error = 'Invalid verification code.';
            $this->code  = '';

            return;
        }

        $this->completeStepUp();
    }

    #[On( 'webauthn-step-up-complete' )]
    public function verifyWebAuthn( array $response ): void
    {
        // Server-side WebAuthn assertion verification lives in
        // artisanpack-ui/security-advanced-auth. Until an app wires its own
        // verifier into this dispatch, refuse to complete the step-up so a
        // crafted Livewire event can't satisfy the gate by itself.
        $this->error = 'WebAuthn verification is not wired up on this server.';
    }

    #[On( 'biometric-step-up-complete' )]
    public function verifyBiometric( array $response ): void
    {
        // Same reasoning as verifyWebAuthn — biometric verification belongs
        // to security-advanced-auth and must be performed server-side before
        // the step-up gate is released.
        $this->error = 'Biometric verification is not wired up on this server.';
    }

    public function getMethodLabel( string $method ): string
    {
        return match ( $method ) {
            'password'  => 'Password',
            '2fa'       => 'Two-factor code',
            'webauthn'  => 'Security Key',
            'biometric' => 'Biometric',
            default     => ucfirst( $method ),
        };
    }

    public function getMethodIcon( string $method ): string
    {
        return match ( $method ) {
            'password'  => 'fas fa-key',
            '2fa'       => 'fas fa-mobile-alt',
            'webauthn'  => 'fas fa-usb',
            'biometric' => 'fas fa-fingerprint',
            default     => 'fas fa-shield-alt',
        };
    }

    public function render()
    {
        return view( 'security-auth::livewire.step-up-authentication-modal' );
    }

    protected function completeStepUp(): void
    {
        StepUpAuthentication::complete();

        RateLimiter::clear( $this->triesKey( Auth::user() ) );

        // The property can be set from the browser, so it is checked again.
        $this->redirectUrl = $this->safeRedirect( $this->redirectUrl );

        // Used once. Otherwise a later confirmation would lead to the old page.
        session()->forget( 'step_up_intended_url' );

        $this->show = false;

        if ( $this->redirectUrl ) {
            $this->redirect( $this->redirectUrl );
        } else {
            $this->dispatch( 'step-up-complete' );
        }
    }

    /**
     * Whether this person can confirm with a two-factor code.
     *
     * @since 1.0.2
     */
    protected function canUseTwoFactor( Authenticatable $user ): bool
    {
        if ( ! method_exists( $user, 'hasTwoFactorEnabled' ) || ! $user->hasTwoFactorEnabled() ) {
            return false;
        }

        if ( method_exists( $user, 'validateTwoFactorCode' ) ) {
            return true;
        }

        try {
            app( TwoFactorManager::class )->provider();

            return true;
        } catch ( Throwable ) {
            return false;
        }
    }

    /**
     * Count a try, and stop after five wrong ones in 15 minutes.
     *
     * @since 1.0.2
     */
    protected function tooManyTries( Authenticatable $user ): bool
    {
        $key = $this->triesKey( $user );

        // Counted first, so that requests at the same moment can't share a try.
        if ( RateLimiter::hit( $key, 900 ) > 5 ) {
            $this->error = __( 'Too many tries. Please try again in :minutes minute(s).', [
                'minutes' => (int) ceil( RateLimiter::availableIn( $key ) / 60 ),
            ] );

            return true;
        }

        return false;
    }

    protected function triesKey( ?Authenticatable $user ): string
    {
        return 'step-up:' . $user?->getAuthIdentifier();
    }

    /**
     * Allow only paths in this app and web addresses on its host, to avoid
     * an open redirect through the Livewire event payload.
     */
    protected function safeRedirect( ?string $url ): ?string
    {
        // Browsers read a backslash as a slash and drop tabs and line breaks,
        // so `/\host` and `/<tab>/host` would lead to another site.
        if ( null === $url || '' === $url || 1 === preg_match( '/[\x00-\x20\x7F\\\\]/', $url ) ) {
            return null;
        }

        if ( str_starts_with( $url, '/' ) ) {
            return str_starts_with( $url, '//' ) ? null : $url;
        }

        $parsed = parse_url( $url );
        $appUrl = parse_url( (string) config( 'app.url' ) );

        if ( ! $parsed || empty( $parsed['host'] ) || empty( $appUrl['host'] ?? null ) ) {
            return null;
        }

        if ( ! in_array( strtolower( $parsed['scheme'] ?? '' ), ['http', 'https'], true ) || isset( $parsed['user'] ) ) {
            return null;
        }

        return $parsed['host'] === $appUrl['host'] ? $url : null;
    }
}
