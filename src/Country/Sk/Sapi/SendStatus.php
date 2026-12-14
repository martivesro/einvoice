<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** The "status" of a send response. */
enum SendStatus: string
{
    /** Technical receipt by the provider only: not validation, delivery or legal effect. */
    case Accepted = 'ACCEPTED';
    case Rejected = 'REJECTED';
}
