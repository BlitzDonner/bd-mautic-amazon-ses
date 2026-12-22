<?php

namespace MauticPlugin\AmazonSESBundle;

use Mautic\IntegrationsBundle\Bundle\AbstractPluginBundle;

// B&D 22.12.2026 (#CO8): Installationen ohne symfony/amazon-mailer im Mautic-Kern laden die mitgelieferten Pakete
// (Mailer/pakete). So übersteht der Versand ein Mautic-Update, das vendor/ neu schreibt. Eine Kern-Installation hat Vorrang.
if (is_dir(__DIR__.'/Mailer/pakete') && !class_exists(\Symfony\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory::class)) {
    $lader = new \Composer\Autoload\ClassLoader();
    $lader->addPsr4('Symfony\\Component\\Mailer\\Bridge\\Amazon\\', __DIR__.'/Mailer/pakete/symfony/amazon-mailer');
    $lader->addPsr4('AsyncAws\\Core\\', __DIR__.'/Mailer/pakete/async-aws/core/src');
    $lader->addPsr4('AsyncAws\\Ses\\', __DIR__.'/Mailer/pakete/async-aws/ses/src');
    $lader->register();
}


class AmazonSESBundle extends AbstractPluginBundle
{
    public const AMAZON_SES_API_SCHEME = 'ses+api';
}
