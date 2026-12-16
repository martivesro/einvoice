<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Signature;

/**
 * How far the signature of an SMP answer was checked. Failures (a wrong
 * digest or signature value, an untrusted signer when trust anchors were
 * given) never reach a result: they throw SignatureVerificationException.
 */
enum SignatureStatus: string
{
    /** The signature matches the content and the signer chains to your trust anchors. */
    case Trusted = 'trusted';

    /**
     * The signature matches the content and the certificate in the answer,
     * but no trust anchors were given, so anyone could have made it. Shows
     * that the answer is intact, not who wrote it.
     */
    case SignerNotChecked = 'signer-not-checked';

    /** Nothing was checked: ext-openssl is not loaded. */
    case NotVerified = 'not-verified';

    /** The answer is not signed by design (an SMP service group). */
    case Unsigned = 'unsigned';
}
