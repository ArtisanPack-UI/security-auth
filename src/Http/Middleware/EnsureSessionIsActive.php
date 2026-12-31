<?php

/**
 * EnsureSessionIsActive middleware.
 *
 * @package    ArtisanPack_UI
 * @subpackage SecurityAuth
 *
 * @author     Jacob Martella <support@artisanpackui.dev>
 *
 * @since      1.0.2
 */

declare( strict_types=1 );

namespace ArtisanPackUI\SecurityAuth\Http\Middleware;

use ArtisanPackUI\SecurityAuth\Authentication\Session\AdvancedSessionManager;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a browser out once its recorded session was ended or has run out.
 *
 * Opt-in, through the `session.active` alias. A browser without a recorded
 * session is let through, so adding this doesn't sign out anyone who signed in
 * before the app started to record sessions.
 *
 * @since 1.0.2
 */
class EnsureSessionIsActive
{
    /**
     * Create a new middleware instance.
     *
     * @since 1.0.2
     */
    public function __construct(
        protected AdvancedSessionManager $sessionManager,
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @since 1.0.2
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle( Request $request, Closure $next ): Response
    {
        $user = Auth::user();

        if ( ! $user || ! session()->has( 'advanced_session_id' ) ) {
            return $next( $request );
        }

        $session = $this->sessionManager->getCurrentSession( $request );

        if ( ! $session
            || (string) $session->user_id !== (string) $user->getAuthIdentifier()
            || ! $session->isActive()
            || $this->sessionManager->isSessionExpired( $session )
        ) {
            return $this->signOut( $request );
        }

        // Once a minute is precise enough, and saves a write on every request. With
        // a short idle timeout it's a tenth of that, so nobody is signed out early.
        $idleSeconds = 60 * (int) config( 'artisanpack.security-auth.advanced_sessions.timeouts.idle_minutes', 30 );
        $interval    = min( 60, intdiv( $idleSeconds, 10 ) );

        if ( null === $session->last_activity_at || $session->last_activity_at->lt( now()->subSeconds( $interval ) ) ) {
            $this->sessionManager->touchSession( $session );
        }

        return $next( $request );
    }

    /**
     * Sign this browser out and say why.
     *
     * @since 1.0.2
     */
    protected function signOut( Request $request ): Response
    {
        $message = __( 'Your session has ended. Please sign in again.' );

        // Also renews the "remember me" token, so this browser's cookie stops working.
        Auth::logout();

        session()->invalidate();
        session()->regenerateToken();

        if ( $request->expectsJson() ) {
            // Thrown, because Livewire 4 only stops an update for a redirect and
            // would ignore a returned response.
            throw new HttpResponseException( response()->json( ['error' => $message], 401 ) );
        }

        $redirect = Route::has( 'login' )
            ? redirect()->route( 'login' )
            : redirect()->to( url( '/' ) );

        return $redirect->with( 'error', $message );
    }
}
