<?php

namespace MauticPlugin\AmazonSESBundle\Services\AmazonSES;

/**
 * B&D 16.12.2026 (#CAG): Signaturprüfung für SNS-Meldungen nach AWS-Vorgabe
 * (https://docs.aws.amazon.com/sns/latest/dg/sns-verify-signature-of-message.html).
 * SignatureVersion 1 (SHA1) und 2 (SHA256); Zertifikat nur von https://sns.<region>.amazonaws.com/….pem.
 * Das Zertifikat holt der übergebene Callback (mit Cache); so bleibt die Klasse ohne Netz testbar.
 */
class SnsSignature
{
    public const HOST_PATTERN = '/^sns\.[a-z0-9-]{3,}\.amazonaws\.com(\.cn)?\z/';

    /** Felder des kanonischen Strings je Type, in dieser Reihenfolge. */
    private const SIGNED_FIELDS = [
        'Notification'             => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation'  => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /** @var callable(string): string liefert den PEM-Inhalt zu einer (bereits geprüften) URL */
    private $fetchCert;

    public function __construct(callable $fetchCert)
    {
        $this->fetchCert = $fetchCert;
    }

    /** @throws \InvalidArgumentException bei jeder Abweichung */
    public function validate(array $m): void
    {
        $type = $m['Type'] ?? '';
        if (!is_string($type) || !isset(self::SIGNED_FIELDS[$type])) {
            throw new \InvalidArgumentException('Unbekannter Type');
        }
        foreach (['Signature', 'SignatureVersion', 'SigningCertURL'] as $k) {
            if (empty($m[$k]) || !is_string($m[$k])) {
                throw new \InvalidArgumentException("Feld fehlt: $k");
            }
        }
        $algo = match ($m['SignatureVersion']) {
            '1'     => OPENSSL_ALGO_SHA1,
            '2'     => OPENSSL_ALGO_SHA256,
            default => throw new \InvalidArgumentException('SignatureVersion nicht unterstützt'),
        };
        self::assertAwsUrl($m['SigningCertURL'], true);

        $key = openssl_pkey_get_public(($this->fetchCert)($m['SigningCertURL']));
        $sig = base64_decode($m['Signature'], true);
        if (!$key || false === $sig) {
            throw new \InvalidArgumentException('Zertifikat oder Signatur unlesbar');
        }
        if (1 !== openssl_verify(self::stringToSign($m, $type), $sig, $key, $algo)) {
            throw new \InvalidArgumentException('Signatur ungültig');
        }
    }

    /** Nur https, Host sns.<region>.amazonaws.com, ohne Benutzerangabe, Port 443; Zertifikat zusätzlich .pem. */
    public static function assertAwsUrl(string $url, bool $pem = false): void
    {
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass'])
            || (isset($p['port']) && 443 !== $p['port'])
            || !preg_match(self::HOST_PATTERN, $p['host'] ?? '')
            || ($pem && !str_ends_with($p['path'] ?? '', '.pem'))) {
            throw new \InvalidArgumentException('URL nicht von sns.<region>.amazonaws.com');
        }
    }

    private static function stringToSign(array $m, string $type): string
    {
        $s = '';
        foreach (self::SIGNED_FIELDS[$type] as $k) {
            // Subject ist optional und fehlt dann im String
            if (isset($m[$k])) {
                $s .= $k."\n".$m[$k]."\n";
            }
        }

        return $s;
    }
}
