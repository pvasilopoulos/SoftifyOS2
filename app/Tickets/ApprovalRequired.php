<?php
declare(strict_types=1);

namespace App\Tickets;

use RuntimeException;

/** Η μετάβαση κατάστασης χρειάζεται έγκριση: ο καλών μπορεί να ζητήσει έγκριση από τον $approverId */
final class ApprovalRequired extends RuntimeException
{
    public function __construct(public readonly int $toStatusId, public readonly int $approverId, string $message)
    {
        parent::__construct($message);
    }
}
