<?php
declare(strict_types=1);

namespace App\Integrations;

/** Ο χρήστης δεν έχει (πλέον) συνδεδεμένο λογαριασμό Microsoft 365 */
final class NotConnected extends \RuntimeException
{
}
