<?php

// Test am Ziel (#CAG): gefälschte Meldungen per HTTP an den Live-Callback dürfen keinen Kontakt sperren.
// Aufruf auf dem Server: php faelschung-test.php <mautic-wurzel> <callback-url> <topic-arn>
// Legt den Testkontakt fälschung@example.invalid an und löscht ihn am Ende.
declare(strict_types=1);

[$self, $root, $url, $topic] = $argv + [null, null, null, null];
chdir($root);
require $root.'/autoload.php';
$kernel = new AppKernel('prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$p = $kernel->getContainer()->get('mautic.helper.core_parameters')->get('db_table_prefix') ?? '';

$mail = 'faelschung-cag@example.invalid';
$db->executeStatement("DELETE FROM {$p}leads WHERE email = ?", [$mail]);
$db->executeStatement("INSERT INTO {$p}leads (date_added, email, points, date_identified) VALUES (NOW(), ?, 0, NOW())", [$mail]);
$id = (int) $db->fetchOne("SELECT id FROM {$p}leads WHERE email = ?", [$mail]);

$event = json_encode(['eventType' => 'Bounce', 'bounce' => ['bounceType' => 'Permanent', 'bouncedRecipients' => [['emailAddress' => $mail, 'diagnosticCode' => 'fake']]]]);
$huelle = ['Type' => 'Notification', 'MessageId' => 'fake-1', 'TopicArn' => $topic, 'Message' => $event, 'Timestamp' => '2026-12-16T12:00:00.000Z',
    'SignatureVersion' => '2', 'Signature' => base64_encode(str_repeat('x', 256)),
    'SigningCertURL' => 'https://sns.eu-central-2.amazonaws.com/SimpleNotificationService-0000000000000000000000.pem'];
$faelle = [
    'Raw (ohne Hülle)' => $event,
    'Hülle, erfundene Signatur, AWS-Zertifikat' => json_encode($huelle),
    'Hülle, Zertifikat von fremdem Host' => json_encode(['SigningCertURL' => 'https://evil.example/c.pem'] + $huelle),
    'Hülle, fremdes Topic' => json_encode(['TopicArn' => 'arn:aws:sns:eu-central-2:111111111111:fremd'] + $huelle),
];
$ok = true;
foreach ($faelle as $name => $body) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: text/plain; charset=UTF-8', 'x-amz-sns-message-type: Notification']]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $dnc = (int) $db->fetchOne("SELECT COUNT(*) FROM {$p}lead_donotcontact WHERE lead_id = ?", [$id]);
    $gut = 403 === $code && 0 === $dnc;
    $ok = $ok && $gut;
    echo ($gut ? 'OK   ' : 'FAIL ')."$name: HTTP $code, DNC-Zeilen $dnc\n";
}
$db->executeStatement("DELETE FROM {$p}leads WHERE id = ?", [$id]);
exit($ok ? 0 : 1);
