<?php

namespace App\Infrastructure\Database;

final class MongoTransport
{
    public static function secureUri(string $uri): bool
    {
        if (! str_starts_with($uri, 'mongodb://') && ! str_starts_with($uri, 'mongodb+srv://')) {
            return false;
        }
        if (! preg_match('~\Amongodb(?:\+srv)?://[^/?#]+(?:/[^?#]*)?(?:\?[^#]*)?\z~D', $uri)) {
            return false;
        }
        $tls = str_starts_with($uri, 'mongodb+srv://');
        $seen = [];
        foreach (explode('&', explode('?', $uri, 2)[1] ?? '') as $option) {
            [$key, $value] = array_pad(explode('=', $option, 2), 2, '');
            $key = strtolower(rawurldecode($key));
            $value = strtolower(rawurldecode($value));
            if (in_array($key, ['tls', 'ssl'], true)) {
                if (isset($seen['tls']) || ! in_array($value, ['true', '1'], true)) {
                    return false;
                }
                $seen['tls'] = true;
                $tls = true;
            }
            if (in_array($key, ['tlsinsecure', 'tlsallowinvalidcertificates', 'tlsallowinvalidhostnames'], true)
                && ! in_array($value, ['false', '0'], true)) {
                return false;
            }
        }

        return $tls;
    }
}
