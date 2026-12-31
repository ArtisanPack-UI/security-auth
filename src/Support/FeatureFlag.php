<?php

/**
 * Reads on/off settings.
 *
 * @package    ArtisanPack_UI
 * @subpackage SecurityAuth
 *
 * @author     Jacob Martella <support@artisanpackui.dev>
 *
 * @since      1.0.2
 */

declare( strict_types=1 );

namespace ArtisanPackUI\SecurityAuth\Support;

/**
 * Reads a setting that is either a plain boolean or an array with an `enabled` key.
 *
 * @since 1.0.2
 */
class FeatureFlag
{
    /**
     * Whether the setting is on.
     *
     * An array without an `enabled` key counts as on, because someone configured it.
     *
     * @since 1.0.2
     *
     * @param  mixed  $setting  The setting as it is in the config.
     * @param  bool  $default  The answer when the setting is missing.
     */
    public static function isOn( mixed $setting, bool $default ): bool
    {
        if ( null === $setting ) {
            return $default;
        }

        if ( is_array( $setting ) ) {
            return (bool) ( $setting['enabled'] ?? true );
        }

        return (bool) $setting;
    }

    /**
     * The options of a setting, or an empty array for a plain boolean.
     *
     * @since 1.0.2
     *
     * @param  mixed  $setting  The setting as it is in the config.
     *
     * @return array<string, mixed>
     */
    public static function options( mixed $setting ): array
    {
        return is_array( $setting ) ? $setting : [];
    }
}
