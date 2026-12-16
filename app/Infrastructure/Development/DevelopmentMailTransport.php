<?php

namespace App\Infrastructure\Development;

use GuzzleHttp\Client as HttpClient;
use Illuminate\Mail\Transport\ResendTransport;
use Psr\Http\Client\ClientInterface;
use Resend\Client;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;

final class DevelopmentMailTransport
{
    public static function make(?ClientInterface $http = null): ResendTransport
    {
        // Pin the HTTPS destination; never honor RESEND_BASE_URL or follow redirects.
        $http ??= new HttpClient(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false, 'verify' => true]);

        return new ResendTransport(new Client(new HttpTransporter($http, BaseUri::from('api.resend.com'),
            Headers::withAuthorization(ApiKey::from((string) config('services.resend.key'))))));
    }
}
