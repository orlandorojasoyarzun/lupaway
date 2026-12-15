<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

/**
 * In production the application is behind the proxy of Railway: the address that it sees is the proxy's, and the page
 * arrives to it by http even if the person asked for https. It has to believe what the proxy says about the person, and
 * only the proxy, and not everything that a request says about itself.
 */
function probe(array $headers = [], ?string $trusted = '*', string $from = '127.0.0.1'): TestResponse
{
    config(['app.trusted_proxies' => $trusted]);

    Route::middleware('web')->get('/proxy-probe', function (Request $request) {
        session(['seen' => true]);

        return response()->json([
            'ip' => $request->ip(),
            'secure' => $request->secure(),
            'host' => $request->getHost(),
            'url' => URL::to('/somewhere'),
        ]);
    });

    return test()->withServerVariables(['REMOTE_ADDR' => $from])->withHeaders($headers)->getJson('/proxy-probe');
}

/**
 * What the file of settings says about the trusted proxies when the environment has the variable with this value. The
 * variable is put in the three places where Laravel looks for it, because it does not overwrite one that is already
 * there, and is left as it was.
 */
function trustedProxiesWhenTheEnvironmentSays(string $value): mixed
{
    $name = 'TRUSTED_PROXIES';
    $before = ['getenv' => getenv($name), 'env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null];

    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;

    try {
        return (require config_path('app.php'))['trusted_proxies'];
    } finally {
        $before['getenv'] === false ? putenv($name) : putenv("$name={$before['getenv']}");

        foreach (['env' => '_ENV', 'server' => '_SERVER'] as $key => $global) {
            if ($before[$key] === null) {
                unset($GLOBALS[$global][$name]);
            } else {
                $GLOBALS[$global][$name] = $before[$key];
            }
        }
    }
}

afterEach(function () {
    // The trusted proxies are a state of the class and would pass from one test to the next.
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

describe('who the proxy says it is', function () {
    it('is believed when the proxy is trusted: the address is the one of the person, not the one of the proxy', function () {
        probe(['X-Forwarded-For' => '203.0.113.9'])->assertJsonPath('ip', '203.0.113.9');
    });

    it('is ignored when no proxy is trusted, so anybody who writes the header does not choose their own address', function () {
        probe(['X-Forwarded-For' => '203.0.113.9'], trusted: null)->assertJsonPath('ip', '127.0.0.1');
    });

    it('is ignored when it comes from an address that is not a trusted one', function () {
        probe(['X-Forwarded-For' => '203.0.113.9'], trusted: '10.0.0.1', from: '198.51.100.7')->assertJsonPath('ip', '198.51.100.7');
    });

    it('is believed when it comes from one of a list of trusted addresses, separated by commas', function () {
        probe(['X-Forwarded-For' => '203.0.113.9'], trusted: '10.0.0.1, 198.51.100.7', from: '198.51.100.7')->assertJsonPath('ip', '203.0.113.9');
    });

    it('is not believed about its name: the host stays the one of the application, because the links of the emails are built from it', function () {
        probe(['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-For' => '203.0.113.9'])
            ->assertJsonPath('host', 'localhost');
    });
});

describe('https behind the proxy', function () {
    it('is the scheme of the page when the proxy says that the person came by https, so the links are not http', function () {
        $response = probe(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9']);

        $response->assertJsonPath('secure', true);
        expect($response->json('url'))->toStartWith('https://');
    });

    it('is not the scheme of the page when no proxy is trusted', function () {
        probe(['X-Forwarded-Proto' => 'https'], trusted: null)->assertJsonPath('secure', false);
    });

    it('marks the cookie of the session as secure when the person came by https', function () {
        $cookies = probe(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])->baseResponse->headers->getCookies();
        $session = collect($cookies)->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        expect($session)->not->toBeNull()->and($session->isSecure())->toBeTrue()->and($session->isHttpOnly())->toBeTrue();
    });
});

describe('the limit of the map, behind the proxy', function () {
    it('is counted by person and not by proxy, so one person who asks too much does not take away the map from the others', function () {
        config(['app.trusted_proxies' => '*']);
        $window = '/map/places?south=-40&west=-73&north=-38&east=-71';
        $asking = fn (string $address) => test()->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeaders(['X-Forwarded-For' => $address])->getJson($window);

        foreach (range(1, 120) as $ignored) {
            $asking('203.0.113.9')->assertOk();
        }

        $asking('203.0.113.9')->assertStatus(429);
        $asking('203.0.113.10')->assertOk();
    });
});

describe('the setting', function () {
    it('trusts nobody until it is told to, so the editor and the tests behave as they did', function () {
        expect(config('app.trusted_proxies'))->toBeNull();
    });

    it('is read from the variable TRUSTED_PROXIES of the environment, even when it was already there, as it is when the example is copied', function () {
        expect(trustedProxiesWhenTheEnvironmentSays('*'))->toBe('*')
            ->and(trustedProxiesWhenTheEnvironmentSays('10.0.0.1,10.0.0.2'))->toBe('10.0.0.1,10.0.0.2');
    });

    it('is nobody when the variable is empty, as it is when the example is copied', function () {
        expect(trustedProxiesWhenTheEnvironmentSays(''))->toBeNull();
    });

    it('is written in the example of the environment, with a note of what it is for', function () {
        expect(file_get_contents(base_path('.env.example')))->toContain('TRUSTED_PROXIES=');
    });
});

describe('the health of the application', function () {
    it('is answered at /up with no session and no database, so Railway knows that the application is alive', function () {
        test()->get('/up')->assertOk();
    });
});
