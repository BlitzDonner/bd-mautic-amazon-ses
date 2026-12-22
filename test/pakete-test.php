<?php

// Test (#CO8): Der Ladeblock in AmazonSESBundle.php liefert die Pakete nur, wenn sie im Mautic-Kern fehlen.
// Aufruf: php test/pakete-test.php <mautic-wurzel>  (braucht vendor/ von Mautic)
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
require $root.'/vendor/autoload.php';
$klassen = [
    'symfony/amazon-mailer' => Symfony\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory::class,
    'async-aws/core' => AsyncAws\Core\Configuration::class,
    'async-aws/ses' => AsyncAws\Ses\SesClient::class,
];
$imKern = class_exists($klassen['symfony/amazon-mailer']);
$vorher = count(spl_autoload_functions());
require __DIR__.'/../AmazonSESBundle.php';
$neu = count(spl_autoload_functions()) - $vorher;

$ok = $neu === ($imKern ? 0 : 1);
echo ($ok ? 'OK   ' : 'FAIL ').($imKern ? 'Pakete im Kern: kein zusätzlicher Lader' : 'Pakete fehlen im Kern: Lader registriert')."\n";
foreach ($klassen as $paket => $klasse) {
    $soll = realpath($imKern ? "$root/vendor/$paket" : __DIR__."/../Mailer/pakete/$paket");
    $gut = class_exists($klasse) && $soll && str_starts_with((string) realpath((new ReflectionClass($klasse))->getFileName()), $soll);
    echo ($gut ? 'OK   ' : 'FAIL ')."$paket aus ".($imKern ? 'vendor/' : 'Mailer/pakete/')."\n";
    $ok = $ok && $gut;
}
exit($ok ? 0 : 1);
