<?php

/**
 * AdvancedSessionManager session management class.
 *
 * @package    ArtisanPack_UI
 * @subpackage SecurityAuth
 *
 * @author     Jacob Martella <support@artisanpackui.dev>
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\SecurityAuth\Authentication\Session;

use ArtisanPackUI\SecurityAuth\Authentication\Contracts\SessionSecurityInterface;
use ArtisanPackUI\SecurityAuth\Models\UserSession;
use ArtisanPackUI\SecurityAuth\Support\FeatureFlag;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class AdvancedSessionManager implements SessionSecurityInterface
{
    /**
     * Create a new secure session for the user.
     */
    public function createSession( Authenticatable $user, Request $request, string $authMethod, array $metadata = [] ): UserSession
    {
        // Generate session ID
        $sessionId = Str::random( 64 );

        // Get device if available
        $deviceId = $metadata['device_id'] ?? null;

        // Get location
        $location = $this->getLocationFromRequest( $request );

        // Calculate expiration
        $absoluteMinutes = config( 'artisanpack.security-auth.advanced_sessions.timeouts.absolute_minutes', 480 );
        $expiresAt       = now()->addMinutes( $absoluteMinutes );

        $session = UserSession::create( [
            'id'               => $sessionId,
            'user_id'          => $user->getAuthIdentifier(),
            'device_id'        => $deviceId,
            'ip_address'       => $request->ip(),
            'user_agent'       => $request->userAgent(),
            'location'         => $location,
            'auth_method'      => $authMethod,
            'is_current'       => true,
            'last_activity_at' => now(),
            'expires_at'       => $expiresAt,
            'created_at'       => now(),
        ] );

        // Persist the new session id where getCurrentSession() looks for it,
        // otherwise the DB row exists but the request can't find its own session.
        session()->put( 'advanced_session_id', $session->id );

        return $session;
    }

    /**
     * Validate session bindings.
     */
    public function validateSessionBindings( UserSession $session, Request $request ): array
    {
        $violations = [];
        $config     = config( 'artisanpack.security-auth.advanced_sessions.binding', [] );

        // IP address binding
        if ( FeatureFlag::isOn( $config['ip_address'] ?? null, true ) ) {
            $strictness = FeatureFlag::options( $config['ip_address'] ?? null )['strictness'] ?? 'subnet';
            if ( ! $this->validateIpBinding( $session->ip_address, $request->ip(), $strictness ) ) {
                $violations[] = 'ip_address';
            }
        }

        // User agent binding
        if ( FeatureFlag::isOn( $config['user_agent'] ?? null, true ) ) {
            $strictness = FeatureFlag::options( $config['user_agent'] ?? null )['strictness'] ?? 'exact';
            if ( ! $this->validateUserAgentBinding( $session->user_agent, $request->userAgent(), $strictness ) ) {
                $violations[] = 'user_agent_mismatch';
            }
        }

        return [
            'valid'      => empty( $violations ),
            'violations' => $violations,
        ];
    }

    /**
     * Update session activity timestamp.
     */
    public function touchSession( UserSession $session ): void
    {
        $session->touchActivity();
    }

    /**
     * Rotate the session ID by creating a new session and deleting the old one.
     *
     * This method creates a new session record with a fresh ID while preserving
     * all session metadata, then deletes the old session record. The operation
     * is wrapped in a transaction to ensure atomicity.
     */
    public function rotateSession( UserSession $session ): UserSession
    {
        $newSession = DB::transaction( function () use ( $session ) {
            // SELECT ... FOR UPDATE so two parallel rotations of the same row
            // serialize instead of inserting duplicate replacement rows. Read
            // attributes from the locked instance (not the stale caller copy).
            $locked = UserSession::query()->lockForUpdate()->find( $session->id );

            if ( null === $locked ) {
                throw new RuntimeException( 'Session has already been rotated or terminated.' );
            }

            $newSession = UserSession::create( [
                'id'               => Str::random( 64 ),
                'user_id'          => $locked->user_id,
                'device_id'        => $locked->device_id,
                'ip_address'       => $locked->ip_address,
                'user_agent'       => $locked->user_agent,
                'location'         => $locked->location,
                'payload'          => $locked->payload,
                'auth_method'      => $locked->auth_method,
                'is_current'       => $locked->is_current,
                'last_activity_at' => now(),
                'expires_at'       => $locked->expires_at,
                'created_at'       => now(),
            ] );

            // A request that started before this one still knows the old ID, and may
            // store it again when it ends. See getCurrentSession(). Kept before the
            // old row goes, so that there is no moment without either.
            Cache::put( $this->rotatedKey( $locked->id ), $newSession->id, now()->addMinutes( $this->idleMinutes() ) );

            UserSession::where( 'id', $locked->id )->delete();

            return $newSession;
        } );

        // Session-store writes belong outside the DB transaction.
        session()->put( 'advanced_session_id', $newSession->id );

        return $newSession;
    }

    /**
     * Terminate a specific session.
     */
    public function terminateSession( string $sessionId ): bool
    {
        return (bool) UserSession::where( 'id', $sessionId )->delete();
    }

    /**
     * Terminate all sessions except the current one.
     */
    public function terminateOtherSessions( Authenticatable $user, string $currentSessionId ): int
    {
        return UserSession::where( 'user_id', $user->getAuthIdentifier() )
            ->where( 'id', '!=', $currentSessionId )
            ->delete();
    }

    /**
     * Terminate all sessions for a user.
     */
    public function terminateAllSessions( Authenticatable $user ): int
    {
        return UserSession::where( 'user_id', $user->getAuthIdentifier() )->delete();
    }

    /**
     * Get all active sessions for a user.
     */
    public function getUserSessions( Authenticatable $user ): Collection
    {
        return UserSession::where( 'user_id', $user->getAuthIdentifier() )
            ->active()
            ->latestActivity()
            ->get();
    }

    /**
     * Get the current session.
     */
    public function getCurrentSession( Request $request ): ?UserSession
    {
        // Look up by Laravel session ID stored in metadata, or by is_current flag
        $customSessionId = session()->get( 'advanced_session_id' );

        if ( ! $customSessionId ) {
            return null;
        }

        $session = UserSession::where( 'id', $customSessionId )->first();

        // Rotated in the meantime: go on with the record that replaced it.
        while ( ! $session && $customSessionId = Cache::get( $this->rotatedKey( $customSessionId ) ) ) {
            $session = UserSession::where( 'id', $customSessionId )->first();

            if ( $session ) {
                session()->put( 'advanced_session_id', $session->id );
            }
        }

        return $session;
    }

    /**
     * Check if concurrent session limit is exceeded.
     */
    public function isSessionLimitExceeded( Authenticatable $user ): bool
    {
        $maxSessions  = config( 'artisanpack.security-auth.advanced_sessions.concurrent_sessions.max_sessions', 5 );
        $currentCount = UserSession::where( 'user_id', $user->getAuthIdentifier() )
            ->active()
            ->count();

        return $currentCount >= $maxSessions;
    }

    /**
     * Enforce concurrent session limit.
     */
    public function enforceSessionLimit( Authenticatable $user ): int
    {
        if ( ! config( 'artisanpack.security-auth.advanced_sessions.concurrent_sessions.enabled', true ) ) {
            return 0;
        }

        $maxSessions = config( 'artisanpack.security-auth.advanced_sessions.concurrent_sessions.max_sessions', 5 );
        $strategy    = config( 'artisanpack.security-auth.advanced_sessions.concurrent_sessions.strategy', 'oldest' );

        $activeSessions = UserSession::where( 'user_id', $user->getAuthIdentifier() )
            ->active()
            ->orderBy( 'created_at', 'oldest' === $strategy ? 'asc' : 'desc' )
            ->get();

        $terminatedCount = 0;
        $excessCount     = $activeSessions->count() - $maxSessions + 1; // +1 for the new session

        if ( $excessCount > 0 ) {
            $sessionsToTerminate = $activeSessions->take( $excessCount );

            foreach ( $sessionsToTerminate as $session ) {
                $session->delete();
                $terminatedCount++;
            }
        }

        return $terminatedCount;
    }

    /**
     * Check if session is expired.
     */
    public function isSessionExpired( UserSession $session ): bool
    {
        // Check absolute expiration
        if ( $session->expires_at && $session->expires_at->isPast() ) {
            return true;
        }

        // Check idle timeout only if last_activity_at is set
        if ( $session->last_activity_at ) {
            return $session->isIdle( $this->idleMinutes() );
        }

        return false;
    }

    /**
     * Check if session is approaching idle timeout.
     */
    public function isApproachingIdleTimeout( UserSession $session ): bool
    {
        $warningMinutes = config( 'artisanpack.security-auth.advanced_sessions.timeouts.idle_warning_minutes', 25 );

        if ( ! $session->last_activity_at ) {
            return false;
        }

        return $session->last_activity_at->copy()->addMinutes( $warningMinutes )->isPast();
    }

    /**
     * Prune expired sessions.
     */
    public function pruneExpiredSessions(): int
    {
        return UserSession::expired()->delete();
    }

    /**
     * Check if session should be rotated.
     */
    public function shouldRotateSession( UserSession $session ): bool
    {
        if ( ! config( 'artisanpack.security-auth.advanced_sessions.rotation.enabled', true ) ) {
            return false;
        }

        $intervalMinutes = config( 'artisanpack.security-auth.advanced_sessions.rotation.interval_minutes', 15 );

        if ( ! $session->created_at ) {
            return false;
        }

        return $session->created_at->copy()->addMinutes( $intervalMinutes )->isPast();
    }

    /**
     * Get location from request (simplified).
     *
     * @return array<string, mixed>|null
     */
    protected function getLocationFromRequest( Request $request ): ?array
    {
        return [
            'ip'      => $request->ip(),
            'country' => null,
            'region'  => null,
            'city'    => null,
        ];
    }

    /**
     * Validate IP address binding.
     */
    protected function validateIpBinding( ?string $sessionIp, ?string $requestIp, string $strictness ): bool
    {
        $strictness = strtolower( $strictness );

        // 'none' means the binding is intentionally off — only branch where
        // missing metadata is acceptable.
        if ( 'none' === $strictness ) {
            return true;
        }

        // Otherwise fail closed when either side is missing rather than
        // silently waving the request through.
        if ( ! $sessionIp || ! $requestIp ) {
            return false;
        }

        if ( 'exact' === $strictness ) {
            return $sessionIp === $requestIp;
        }

        // Subnet matching
        if ( 'subnet' === $strictness ) {
            // For IPv4, compare first 3 octets
            if ( filter_var( $sessionIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 )
                && filter_var( $requestIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
                $sessionParts = explode( '.', $sessionIp );
                $requestParts = explode( '.', $requestIp );

                return array_slice( $sessionParts, 0, 3 ) === array_slice( $requestParts, 0, 3 );
            }

            // For IPv6, compare first 64 bits
            // Simplified - in production use proper subnet comparison
            return $sessionIp === $requestIp;
        }

        // Unknown strictness: fail closed so a config typo can't silently
        // disable IP binding.
        return false;
    }

    /**
     * Validate user agent binding.
     */
    protected function validateUserAgentBinding( ?string $sessionUa, ?string $requestUa, string $strictness ): bool
    {
        $strictness = strtolower( $strictness );

        if ( 'none' === $strictness ) {
            return true;
        }

        if ( ! $sessionUa || ! $requestUa ) {
            return false;
        }

        if ( 'exact' === $strictness ) {
            return $sessionUa === $requestUa;
        }

        // Browser only - check if browser matches
        if ( 'browser_only' === $strictness ) {
            $sessionBrowser = $this->extractBrowser( $sessionUa );
            $requestBrowser = $this->extractBrowser( $requestUa );

            // null === null would otherwise pass two unrecognised UAs;
            // treat unparseable as a mismatch.
            if ( null === $sessionBrowser || null === $requestBrowser ) {
                return false;
            }

            return $sessionBrowser === $requestBrowser;
        }

        // Unknown strictness: fail closed (same reasoning as validateIpBinding).
        return false;
    }

    /**
     * Extract browser from user agent.
     */
    protected function extractBrowser( string $userAgent ): ?string
    {
        // Edge UAs include "Chrome/" too, so this needs to win before the
        // Chrome branch.
        if ( preg_match( '/Edg\/\d+/i', $userAgent ) ) {
            return 'Edge';
        }
        if ( preg_match( '/Chrome\/\d+/i', $userAgent ) ) {
            return 'Chrome';
        }
        if ( preg_match( '/Firefox\/\d+/i', $userAgent ) ) {
            return 'Firefox';
        }
        if ( preg_match( '/Safari\/\d+/i', $userAgent ) && ! str_contains( $userAgent, 'Chrome' ) ) {
            return 'Safari';
        }

        return null;
    }

    /**
     * Minutes without activity after which a session has run out.
     *
     * @since 1.0.2
     */
    protected function idleMinutes(): int
    {
        return (int) config( 'artisanpack.security-auth.advanced_sessions.timeouts.idle_minutes', 30 );
    }

    /**
     * Cache key under which the ID that replaced a rotated one is kept.
     *
     * @since 1.0.2
     */
    protected function rotatedKey( string $sessionId ): string
    {
        return 'security-auth:rotated-session:' . hash( 'sha256', $sessionId );
    }
}
