<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through Brevo's HTTPS API (https://api.brevo.com/v3/smtp/email).
 *
 * Used on hosts that block SMTP ports, such as Railway's Trial and Hobby plans.
 * Enable with MAIL_MAILER=brevo and BREVO_API_KEY in the environment.
 */
class BrevoTransport extends AbstractTransport
{
    public const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    public function __construct(private ?string $apiKey)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (blank($this->apiKey)) {
            throw new TransportException('BREVO_API_KEY is not set.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();

        $payload = array_filter([
            'sender' => $this->address($from),
            'to' => array_map($this->address(...), $email->getTo()),
            'cc' => array_map($this->address(...), $email->getCc()),
            'bcc' => array_map($this->address(...), $email->getBcc()),
            'replyTo' => ($replyTo = $email->getReplyTo()[0] ?? null) ? $this->address($replyTo) : null,
            'subject' => $email->getSubject(),
            // Brevo takes one body type per request: HTML when there is one, otherwise plain text
            'htmlContent' => $email->getHtmlBody(),
            'textContent' => $email->getHtmlBody() ? null : $email->getTextBody(),
        ]);

        $response = Http::withHeaders(['api-key' => $this->apiKey])
            ->acceptJson()
            ->timeout(15)
            ->post(self::ENDPOINT, $payload);

        if ($response->failed()) {
            throw new TransportException(sprintf(
                'Brevo could not send the email (HTTP %d): %s',
                $response->status(),
                $response->json('message') ?? $response->body(),
            ));
        }

        if ($id = $response->json('messageId')) {
            $message->setMessageId($id);
        }
    }

    /** @return array{email: string, name?: string} */
    private function address(Address $address): array
    {
        return array_filter(['email' => $address->getAddress(), 'name' => $address->getName()]);
    }

    public function __toString(): string
    {
        return 'brevo+api://api.brevo.com';
    }
}
