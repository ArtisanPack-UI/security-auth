<?php

/**
 * SessionManager Livewire component.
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

use ArtisanPackUI\SecurityAuth\Authentication\Session\AdvancedSessionManager;
use ArtisanPackUI\SecurityAuth\Models\UserSession;
use Exception;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class SessionManager extends Component
{
    public array $sessions = [];

    public ?string $currentSessionId = null;

    public ?string $terminatingSessionId = null;

    protected AdvancedSessionManager $sessionManager;

    public function boot( AdvancedSessionManager $sessionManager ): void
    {
        $this->sessionManager = $sessionManager;
    }

    public function mount(): void
    {
        $this->loadSessions();
    }

    public function loadSessions(): void
    {
        $user = Auth::user();

        $this->sessions         = [];
        $this->currentSessionId = null;

        if ( ! $user ) {
            return;
        }

        $this->currentSessionId = $this->findCurrentSessionId( $user );

        $this->sessions = $this->sessionManager->getUserSessions( $user )
            ->map( function ( UserSession $session ): array {
                $agent      = $session->getParsedUserAgent();
                $browser    = $agent['browser'] ?? __( 'Unknown browser' );
                $platform   = $agent['os'] ?? __( 'Unknown system' );
                $deviceType = $this->guessDeviceType( (string) $session->user_agent );

                return [
                    'id'            => $session->id,
                    'device'        => __( ':browser on :system', ['browser' => $browser, 'system' => $platform] ),
                    'ip_address'    => $session->ip_address,
                    'browser'       => $browser,
                    'platform'      => $platform,
                    'device_type'   => $deviceType,
                    'device_icon'   => $this->getDeviceIcon( $deviceType ),
                    'location'      => $session->getLocationDisplay(),
                    'auth_method'   => $session->auth_method,
                    'is_current'    => $session->id === $this->currentSessionId,
                    'started_at'    => $session->created_at?->format( 'M j, Y g:i A' ),
                    'last_activity' => $session->last_activity_at?->diffForHumans() ?? 'Unknown',
                    'expires_at'    => $session->expires_at?->format( 'M j, Y g:i A' ),
                ];
            } )
            ->values()
            ->all();
    }

    public function confirmTerminate( string $sessionId ): void
    {
        $this->terminatingSessionId = $sessionId;
    }

    public function cancelTerminate(): void
    {
        $this->terminatingSessionId = null;
    }

    public function terminateSession( string $sessionId ): void
    {
        $user = Auth::user();

        if ( ! $user ) {
            return;
        }

        // Prevent terminating current session from here. Looked up again,
        // because the public property can be changed in the browser.
        if ( $sessionId === $this->findCurrentSessionId( $user ) ) {
            session()->flash( 'error', 'Use the logout function to end your current session.' );
            $this->terminatingSessionId = null;

            return;
        }

        try {
            // Only a person's own sessions; the ID comes from the browser.
            $isOwn = UserSession::where( 'id', $sessionId )
                ->where( 'user_id', $user->getAuthIdentifier() )
                ->exists();

            if ( $isOwn ) {
                $this->sessionManager->terminateSession( $sessionId );
                session()->flash( 'success', 'Session has been terminated.' );
            } else {
                session()->flash( 'error', 'That session has already ended.' );
            }

            $this->loadSessions();
        } catch ( Exception $e ) {
            Log::error( 'SessionManager::terminateSession failed', [
                'session_id' => $sessionId,
                'exception'  => $e,
            ] );
            session()->flash( 'error', 'Failed to terminate session. Please try again.' );
        }

        $this->terminatingSessionId = null;
    }

    public function terminateAllOtherSessions(): void
    {
        $user = Auth::user();

        if ( ! $user ) {
            return;
        }

        try {
            $count = $this->sessionManager->terminateOtherSessions(
                $user,
                $this->findCurrentSessionId( $user ) ?? '',
            );

            session()->flash( 'success', "{$count} session(s) have been terminated." );
            $this->loadSessions();
        } catch ( Exception $e ) {
            Log::error( 'SessionManager::terminateAllOtherSessions failed', [
                'exception' => $e,
            ] );
            session()->flash( 'error', 'Failed to terminate sessions. Please try again.' );
        }
    }

    public function render()
    {
        return view( 'security-auth::livewire.session-manager' );
    }

    protected function getDeviceIcon( string $deviceType ): string
    {
        return match ( $deviceType ) {
            'desktop' => 'fas fa-desktop',
            'mobile'  => 'fas fa-mobile-alt',
            'tablet'  => 'fas fa-tablet-alt',
            default   => 'fas fa-globe',
        };
    }

    /**
     * The ID of this browser's own recorded session, if it has one.
     *
     * @since 1.0.2
     */
    protected function findCurrentSessionId( Authenticatable $user ): ?string
    {
        $session = $this->sessionManager->getCurrentSession( request() );

        return $session && (string) $session->user_id === (string) $user->getAuthIdentifier() ? $session->id : null;
    }

    /**
     * Guess the kind of device from the user agent.
     *
     * @since 1.0.2
     */
    protected function guessDeviceType( string $userAgent ): string
    {
        return match ( true ) {
            str_contains( $userAgent, 'iPad' ), str_contains( $userAgent, 'Tablet' )   => 'tablet',
            str_contains( $userAgent, 'Mobile' ), str_contains( $userAgent, 'iPhone' ) => 'mobile',
            default                                                                    => 'desktop',
        };
    }
}
