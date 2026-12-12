<?php

namespace PlanetTeamSpeak\TeamSpeak3Framework\Helper;

/**
 * Class SerializeHelper
 * @package PlanetTeamSpeak\TeamSpeak3Framework\Helper
 * @class SerializeHelper
 * @brief Helper methods for the __serialize() and __unserialize() magic methods.
 */
class SerializeHelper
{
    /**
     * Strips the visibility prefix ("\0*\0" or "\0ClassName\0") from property names.
     *
     * Objects serialized with older versions of the framework (using __sleep()) are
     * passed to __unserialize() with mangled property names. Normalizing them keeps
     * such serialized strings (e.g. stored in a session) restorable.
     *
     * @param array $data
     * @return array
     */
    public static function normalize(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && str_starts_with($key, "\0")) {
                $key = substr($key, strrpos($key, "\0") + 1);
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }
}
