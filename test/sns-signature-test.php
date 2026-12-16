<?php

// Test (#CAG): SNS-Signaturprüfung im Callback. Ohne die Korrektur wären die Abweisungen rot
// (der Callback nahm jede Meldung an). Offline: eigenes Schlüsselpaar, kein AWS.
// Aufruf: php test/sns-signature-test.php <mautic-wurzel>  (braucht vendor/ von Mautic)
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
require $root.'/vendor/autoload.php';
require __DIR__.'/../Services/AmazonSES/SnsSignature.php';
require __DIR__.'/../Services/AmazonSES/BouncedEmail.php';
require __DIR__.'/../Services/AmazonSES/BouncedEmailRecipient.php';
require __DIR__.'/../Services/AmazonSES/ComplaintEmail.php';
require __DIR__.'/../EventSubscriber/CallbackSubscriber.php';

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\EmailBundle\Event\TransportWebhookEvent;
use Mautic\EmailBundle\Model\TransportCallback;
use MauticPlugin\AmazonSESBundle\EventSubscriber\CallbackSubscriber;
use MauticPlugin\AmazonSESBundle\Services\AmazonSES\SnsSignature;
use Symfony\Component\HttpFoundation\Request;

function pruefe(bool $ok, string $was): void
{
    echo ($ok ? 'OK   ' : 'FAIL ').$was."\n";
    if (!$ok) {
        $GLOBALS['fehler'] = true;
    }
}

// Schlüsselpaar und selbstsigniertes Zertifikat als "AWS"
$pkey = openssl_pkey_new(['private_key_bits' => 2048]);
$csr = openssl_csr_new(['commonName' => 'sns.test'], $pkey);
openssl_x509_export(openssl_csr_sign($csr, null, $pkey, 1), $pem);
$other = openssl_pkey_new(['private_key_bits' => 2048]); // fremder Schlüssel für Fälschungen

const CERT = 'https://sns.eu-central-2.amazonaws.com/SimpleNotificationService-test.pem';
const TOPIC = 'arn:aws:sns:eu-central-2:159230966791:ses-bd-mautic-events';

function signiert(array $m, string $version, $key): array
{
    $felder = 'Notification' === $m['Type']
        ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
        : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
    $s = '';
    foreach ($felder as $k) {
        if (isset($m[$k])) {
            $s .= $k."\n".$m[$k]."\n";
        }
    }
    openssl_sign($s, $sig, $key, '1' === $version ? OPENSSL_ALGO_SHA1 : OPENSSL_ALGO_SHA256);

    return $m + ['SignatureVersion' => $version, 'Signature' => base64_encode($sig), 'SigningCertURL' => CERT];
}

$sesEvent = json_encode(['eventType' => 'Bounce', 'bounce' => ['bounceType' => 'Permanent']]);
$basis = ['Type' => 'Notification', 'MessageId' => 'm-1', 'TopicArn' => TOPIC, 'Message' => $sesEvent, 'Timestamp' => '2026-12-16T12:00:00.000Z'];
$bestaetigung = ['Type' => 'SubscriptionConfirmation', 'MessageId' => 'm-2', 'TopicArn' => TOPIC, 'Message' => 'x', 'Timestamp' => '2026-12-16T12:00:00.000Z',
    'Token' => 'tok', 'SubscribeURL' => 'https://sns.eu-central-2.amazonaws.com/?Action=ConfirmSubscription&Token=tok'];

$v = new SnsSignature(fn () => $pem);
$wirft = function (array $m) use ($v): bool {
    try {
        $v->validate($m);
    } catch (InvalidArgumentException) {
        return true;
    }

    return false;
};

// echt: beide Versionen, alle Types, mit und ohne Subject
foreach (['1', '2'] as $ver) {
    pruefe(!$wirft(signiert($basis, $ver, $pkey)), "Notification v$ver gültig");
    pruefe(!$wirft(signiert($basis + ['Subject' => 'Betreff'], $ver, $pkey)), "Notification mit Subject v$ver gültig");
    pruefe(!$wirft(signiert($bestaetigung, $ver, $pkey)), "SubscriptionConfirmation v$ver gültig");
    pruefe(!$wirft(signiert(['Type' => 'UnsubscribeConfirmation'] + $bestaetigung, $ver, $pkey)), "UnsubscribeConfirmation v$ver gültig");
}

// gefälscht
pruefe($wirft(signiert($basis, '2', $other)), 'Signatur mit fremdem Schlüssel abgewiesen');
$g = signiert($basis, '2', $pkey);
$g['Message'] = json_encode(['eventType' => 'Bounce', 'bounce' => ['bounceType' => 'Permanent', 'x' => 1]]);
pruefe($wirft($g), 'veränderte Message abgewiesen');
pruefe($wirft($basis), 'unsignierte Meldung abgewiesen');
pruefe($wirft(['eventType' => 'Bounce', 'bounce' => []]), 'Raw-SES-Ereignis ohne Hülle abgewiesen');
foreach ([
    'http://sns.eu-central-2.amazonaws.com/c.pem',
    'https://sns.eu-central-2.amazonaws.com.evil.example/c.pem',
    'https://evil.example/sns.eu-central-2.amazonaws.com/c.pem',
    'https://user@sns.eu-central-2.amazonaws.com/c.pem',
    'https://sns.eu-central-2.amazonaws.com:8443/c.pem',
    'https://s3.eu-central-2.amazonaws.com/c.pem',
    'https://sns.eu-central-2.amazonaws.com/c.txt',
] as $url) {
    $m = signiert($basis, '2', $pkey);
    $m['SigningCertURL'] = $url;
    pruefe($wirft($m), "SigningCertURL abgewiesen: $url");
}
pruefe($wirft(['SignatureVersion' => '3'] + signiert($basis, '2', $pkey)), 'SignatureVersion 3 abgewiesen');

// Subscriber: 403 und nichts verarbeitet; echte Meldung geht durch
class TestHelper extends CoreParametersHelper
{
    public function __construct(private array $werte)
    {
    }

    public function get($name, $default = null)
    {
        return $this->werte[$name] ?? $default;
    }
}

class TestLogger extends Psr\Log\AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
    }
}

class TestSubscriber extends CallbackSubscriber
{
    public int $bounces = 0;

    protected function processBounce()
    {
        ++$this->bounces;
    }
}

$callback = (new ReflectionClass(TransportCallback::class))->newInstanceWithoutConstructor();
$history = [];
$client = function (array $antworten) use (&$history): GuzzleHttp\Client {
    $stack = GuzzleHttp\HandlerStack::create(new GuzzleHttp\Handler\MockHandler($antworten));
    $stack->push(GuzzleHttp\Middleware::history($history));

    return new GuzzleHttp\Client(['handler' => $stack]);
};
$cert = fn () => new GuzzleHttp\Psr7\Response(200, [], $pem);
$aufruf = function (array $payload, ?string $topic, ?GuzzleHttp\Client $http = null) use ($callback, $client, $cert): array {
    $helper = new TestHelper(['mailer_dsn' => 'ses+api://K:S@default?region=eu-central-2', 'amazon_ses_sns_topic_arn' => $topic]);
    $sub = new TestSubscriber($callback, $helper, new TestLogger(), $http ?? $client([$cert()]), new class implements Symfony\Contracts\Translation\TranslatorInterface {
        public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
        {
            return $id;
        }

        public function getLocale(): string
        {
            return 'de';
        }
    });
    $ev = new TransportWebhookEvent(Request::create('/mailer/callback', 'POST', [], [], [], [], json_encode($payload)));
    $sub->processCallbackRequest($ev);

    return [$ev->getResponse()?->getStatusCode(), $sub->bounces];
};

pruefe([403, 0] === $aufruf(['eventType' => 'Bounce', 'bounce' => ['bounceType' => 'Permanent']], TOPIC), 'Raw-Bounce mit Topic-Konfiguration: 403, nicht verarbeitet');
pruefe([403, 0] === $aufruf(signiert($basis, '2', $other), TOPIC), 'gefälschte Hülle: 403, nicht verarbeitet');
pruefe([403, 0] === $aufruf(signiert(['TopicArn' => 'arn:aws:sns:eu-central-2:111111111111:fremd'] + $basis, '2', $pkey), TOPIC), 'fremdes Topic mit gültiger Signatur: 403');
pruefe([200, 1] === $aufruf(signiert($basis, '2', $pkey), TOPIC), 'echte Meldung (v2): 200, Bounce verarbeitet');
pruefe([200, 1] === $aufruf(signiert($basis, '1', $pkey), TOPIC), 'echte Meldung (v1): 200, Bounce verarbeitet');
pruefe([200, 1] === $aufruf(['eventType' => 'Bounce', 'bounce' => ['bounceType' => 'Permanent']], null), 'ohne Topic-Konfiguration bleibt Raw wie bisher (200)');

// Zertifikatsabruf: je Meldung, ohne Cache, ohne Weiterleitung; Abruffehler = 503, nicht 403
$history = [];
$vorher = glob(sys_get_temp_dir().'/sns-cert-*');
pruefe([200, 1] === $aufruf(signiert($basis, '2', $pkey), TOPIC, $client([$cert()])), 'Abruf: Zertifikat per HTTP geholt, 200');
pruefe(1 === count($history) && CERT === (string) $history[0]['request']->getUri() && false === $history[0]['options']['allow_redirects'], 'Abruf: genau ein Request an die SigningCertURL, allow_redirects=false');
$history = [];
$aufruf(signiert($basis, '2', $pkey), TOPIC, $client([$cert()]));
$aufruf(signiert($basis, '2', $pkey), TOPIC, $client([$cert()]));
pruefe(2 === count($history), 'Abruf: jede Meldung holt das Zertifikat neu (kein Cache)');
pruefe($vorher === glob(sys_get_temp_dir().'/sns-cert-*'), 'Abruf: keine Zertifikatsdatei in /tmp');
pruefe([503, 0] === $aufruf(signiert($basis, '2', $pkey), TOPIC, $client([new GuzzleHttp\Exception\ConnectException('timeout', new GuzzleHttp\Psr7\Request('GET', CERT))])), 'Abruf-Timeout: 503');
pruefe([503, 0] === $aufruf(signiert($basis, '2', $pkey), TOPIC, $client([new GuzzleHttp\Psr7\Response(500)])), 'Abruf Status 500: 503');
pruefe([403, 0] === $aufruf(signiert($basis, '2', $pkey), TOPIC, $client([new GuzzleHttp\Psr7\Response(404)])), 'Abruf Status 404 (Zertifikat gibt es nicht): 403');
pruefe([503, 0] === $aufruf(signiert($basis, '2', $pkey), TOPIC, $client([new GuzzleHttp\Psr7\Response(302, ['Location' => 'https://evil.example/c.pem'])])), 'Abruf Weiterleitung: 503, nicht gefolgt');
pruefe([403, 0] === $aufruf(signiert($basis, '2', $pkey), TOPIC, $client([new GuzzleHttp\Psr7\Response(200, [], 'kein Zertifikat')])), 'Abruf liefert Unsinn: 403');
$history = [];
$r = $aufruf(['Type' => 'SubscriptionConfirmation', 'SubscribeURL' => 'https://evil.example/?Action=ConfirmSubscription'], null, $client([]));
pruefe(400 === $r[0] && 0 === count($history), 'SubscribeURL fremd, auch ohne Topic-Konfiguration: 400, kein Abruf');

exit(empty($GLOBALS['fehler']) ? 0 : 1);
