<?php

namespace App\Services\EmailDelivery;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/** Runs before every email the app sends. */
class SkipBouncedAddresses
{
    public function __construct(private readonly Bounces $bounces) {}

    /** @throws BouncedAddressException when nobody is left to send to */
    public function handle(MessageSending $event): void
    {
        // Laravel's own account emails, such as password resets. The person just asked for it, and may have fixed the mailbox.
        if (isset($event->data['__laravel_notification'])) {
            return;
        }

        $message = $event->message;
        $recipients = [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()];
        $bounced = $this->bounces->among(array_map(fn (Address $address) => $address->getAddress(), $recipients));

        if ($bounced === []) {
            return;
        }

        $keep = fn (array $addresses) => array_values(array_filter(
            $addresses, fn (Address $address) => ! in_array(Bounces::normalize($address->getAddress()), $bounced, true),
        ));

        if (! $to = $keep($message->getTo())) {
            throw new BouncedAddressException;
        }

        $message->to(...$to);

        foreach (['Cc' => $keep($message->getCc()), 'Bcc' => $keep($message->getBcc())] as $header => $addresses) {
            $message->getHeaders()->remove($header);

            if ($addresses) {
                $message->getHeaders()->addMailboxListHeader($header, $addresses);
            }
        }
    }
}
