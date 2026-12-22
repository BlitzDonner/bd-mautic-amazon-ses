# Mautic 5 Amazon SES

<p style="text-align: center;">
<img src="Assets/img/icon.png" alt="Amazon SES" width="200"/>
</p>

This plugin enable Mautic 5 to run AWS SES as a email transport and provide a callback to process bounces.
Tested in Mautic 5.0.0 to 5.2.0

## INSTALLATION

1. Get the plugin using

```
composer require pabloveintimilla/mautic-amazon-ses
```

2. Clear cache

```
php bin/console cache:clear
```

3. Install plugin

```
php bin/console mautic:plugins:reload
```

## CONFIGURATION MAUTIC

Be sure to use the `ses+api` as Data Source Name (DSN).
The following is the example for the DSN.
`ses+api://ACCESS_KEY:SECRET_KEY@default?region=REGION`

Follow the steps to setup plugin DSN:

1. Navigate to Configuration > Mail Send Settings
2. Update the following fields leaving rest default or empty,

| Field    | Value         |
| -------- | ------------- |
| Scheme   | `ses+api`     |
| Host     | `default`     |
| Port     | `465`         |
| User     | `<aws-user>`  |
| Password | `<secretKey>` |
| Region   | `<region>`    |

The `<apiKey>` and `<secretKey>` will be a credential access from a user AWS.
The `<region>` is AWS region were run AWS SES in your account

## CONFIGURATION AWS

Process bounces you need to configure an AWS SNS to send a callback to Mautic.

1. Create a SNS topic attached to AWS SES Identity.
2. Configure a suscription:
   - Protocol: HTTPS
   - **Enable raw message delivery** 
   - Endpoint: `URL_MAUTIC`/mailer/callback.
4. Confirm SNS suscription, this plugin automatic activate.

## AUTHOR

👤 **Pablo Veintimilla**

- Twitter: [@pabloveintimilla](https://twitter.com/pabloveintimilla)
- Github: [@pabloveintimilla](https://github.com/pabloveintimilla)

[MailjetGuidePage]: https://dev.mailjet.com/email/guides/getting-started/

## B&D-Fork (Mautic 7, SES-Tenant)

Abzweigung von kuzmany/mautic-amazon-ses (GPL-3.0-or-later), gepflegt von Blitz & Donner.

- Mautic 7: `CallbackSubscriber` nutzt `getContentTypeFormat()`; `BouncedEmail`, `BouncedEmailRecipient` und `ComplaintEmail` sind eigenständig (Paket `teknasyon-teknoloji/aws-ses-notification` entfällt).
- SES-Tenant: `Mailer/TenantSesTransportFactory` dekoriert `mailer.transport_factory.amazon`; `ses+api` sendet mit `TenantName`. Tenant-Name aus dem Kopffeld `X-SES-TENANT` (wird entfernt), sonst aus dem Parameter `amazon_ses_tenant` in `config/local.php`; beides leer = ohne Tenant. IAM-Bedingung `ses:TenantName` erzwingt den Tenant auf AWS-Seite.
- SNS-Signaturprüfung (16.12.2026): Ist in `config/local.php` `amazon_ses_sns_topic_arn` gesetzt, nimmt der Callback nur von AWS signierte Meldungen (SignatureVersion 1 und 2, Zertifikat nur von `sns.<region>.amazonaws.com`) für genau dieses Topic an, sonst 403. Das braucht ein SNS-Abo mit `RawMessageDelivery=false` (Raw delivery trägt keine Signatur). Ohne den Parameter bleibt das alte Verhalten (ungeprüft, Raw) mit Warnung im Log.
- Tests: `php test/tenant-test.php <mautic-wurzel>`, `php test/sns-signature-test.php <mautic-wurzel>`; Versandtest nur an eigene Adresse oder `success@`/`bounce@simulator.amazonses.com`: `test/sendetest-tenant.php`.
- Mitgelieferte Pakete (22.12.2026): `Mailer/pakete` enthält symfony/amazon-mailer 7.4.17 (6c1040bb), async-aws/core 1.30.0 (dc0c2683) und async-aws/ses 1.17.0 (8cf52ad5), unverändert samt Lizenzdateien (MIT). Grund: Das Mautic-Paket bringt sie nicht mit, `composer require` scheitert bei Installationen aus dem ZIP an der Composer-Sicherheitssperre (Kern steht dort als 7.0.0-dev), und ein Mautic-Update schreibt `vendor/` neu. `AmazonSESBundle.php` lädt sie nur, wenn sie im Kern fehlen; eine Installation im Kern hat Vorrang. Test: `php test/pakete-test.php <mautic-wurzel>`.
