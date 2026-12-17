<?php

/**
 * mail-logger.php
 *
 * Writes a copy of every outgoing email to a .txt file in storage/mail-log/,
 * together with what the transport did with it (disabled / sent / error).
 */

function logEmail(string $to, string $subject, string $body, string $from, string $transportResult): void
{
    $logDir = ROOT . 'storage/mail-log';

    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    $timestamp = date('Y-m-d_His');
    $filename  = $logDir . '/' . $timestamp . '_' . uniqid() . '.txt';

    $content  = 'Date: '      . date('Y-m-d H:i:s') . "\n";
    $content .= 'From: '      . $from               . "\n";
    $content .= 'To: '        . $to                 . "\n";
    $content .= 'Subject: '   . $subject            . "\n";
    $content .= 'Transport: ' . $transportResult    . "\n";
    $content .= str_repeat('-', 40) . "\n";
    $content .= $body . "\n";

    file_put_contents($filename, $content);
}
