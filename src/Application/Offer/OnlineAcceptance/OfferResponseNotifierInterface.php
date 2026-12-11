<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Domain\Offer\OfferCustomerResponse;

interface OfferResponseNotifierInterface
{
    /**
     * Sends the mails about a stored customer response. Must not throw:
     * the response is stored already.
     *
     * @param string $token token of the public offer link (for the link in the customer mail)
     * @param ?string $customerCopyAddress additional recipient of the customer mail (e.g. the logged-in portal user)
     */
    public function notify(OfferCustomerResponse $response, string $token, ?string $customerCopyAddress = null): void;
}
