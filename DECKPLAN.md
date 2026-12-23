# Deckplan bd-mautic-amazon-ses

Fork von kuzmany/mautic-amazon-ses (GPL-3.0) für Mautic 7: SES als Mailer (`ses+api`, mit SES-Tenant) und SNS-Callback für Bounces/Complaints. Gepflegt von B&D.

## Wo was
- `EventSubscriber/CallbackSubscriber.php`: SNS-Callback `/mailer/callback`. Bounce setzt DNC (reason 2), Complaint reason 1.
- `Services/AmazonSES/SnsSignature.php`: SNS-Signaturprüfung (v1/v2, Zertifikat nur von `sns.<region>.amazonaws.com`).
- `Mailer/Tenant*`: sendet mit `TenantName` (Parameter `amazon_ses_tenant` in local.php oder Header `X-SES-TENANT`).
- `test/`: `tenant-test.php`, `sns-signature-test.php` (offline, brauchen vendor/ von Mautic, php läuft auf dem Server, nicht lokal), `sendetest-*.php` (Versand über Simulator, nur auf dem Server).

## Betrieb
- bd-mautic: `~/www/mautic.blitzdonner.ch/plugins/AmazonSESBundle` auf Hostpoint (`ssh hostpoint-blitzdonner`), Tenant `bd-mautic`, Config-Set `blitzdonner`, SNS-Thema `ses-bd-mautic-events` (eu-central-2). Cache leeren: `php -d memory_limit=1G bin/console cache:clear`.
- Weitere Installation: The Lab Hotel (Tenant `thelabhotel`).
- RELL und Varellion (`ssh hostpoint-varellion`, `~/www/mautic.rell.ch`, `~/www/mautic.varellion.ch`): Tenant, Config-Set, SNS-Thema `ses-<name>-events`, IAM `ses-<name>-mautic-zuerich`, je seit 23.12.2026.
- **Umstieg von etailors `AmazonSesBundle`:** Die Datenbank vergleicht Bundle-Namen ohne Gross/Klein; `plugins:reload` scheitert mit «Duplicate entry … unique_bundle». Vorher die Zeile in `plugins` auf `AmazonSESBundle` umbenennen, den alten Ordner aus `plugins/` nehmen. Rückweg: ganze Zeile zurücksetzen. Je Installation `~/sicherungen/2026-12-23_csg-ses-<name>/RUECKWEG.txt`.
- Bounce-Test: `php ~/bd-ses-test/sendetest-simulator-bd.php <wurzel> web@blitzdonner.ch blitzdonner "Blitz & Donner"` (Kontakt bounce@simulator wird angelegt und gelöscht).

## Stand
- 16.12.2026 (#CAF): Bounce-Test belegt, Callback verarbeitet Raw-Meldungen (DNC nach 1 s).
- 16.12.2026 (#CAG): Signaturprüfung im Callback (Zertifikat je Meldung geholt, bewusst ohne Cache wegen geteiltem /tmp; Abruffehler 503, ungültige Signatur 403). Braucht Abo ohne Raw delivery und Parameter `amazon_ses_sns_topic_arn`; ohne Parameter unverändert (ungeprüft).
- Entscheid: Signatur beweist nur "von SNS"; erst die TopicArn-Prüfung macht sie wirksam, darum beides zusammen.
- 22.12.2026 (#CO8): `Mailer/pakete` liefert symfony/amazon-mailer, async-aws/core und async-aws/ses mit (Begründung und Versionen im README). Liegt unter `Mailer/`, weil `Config/services.php` diesen Ordner vom Service-Scan ausnimmt. Aktualisieren: Tag aus dem offiziellen Repo per `git archive`, Commit mit `composer.lock` einer Kern-Installation vergleichen. Erste Installation damit: asa (`~/www/mautic.asa.ch` auf Hostpoint, `ssh hostpoint-asa`, Tenant und Config-Set `asa`, SNS-Thema `ses-asa-events`). Blitz & Donner und The Lab Hotel haben die Pakete im Kern und laufen auf ihrem bisherigen Stand.
