<?php

namespace Tests\Support;

/**
 * Stand-in for the "mailer" collaborator CheckoutOrchestrator sends
 * through -- not OSC\OM\Mail itself (which the orchestrator never
 * constructs directly; see DECISIONS.md on why sending is injected).
 */
class FakeMailer
{
    /** @var array{to:string,toName:?string,subject:string,body:string}[] */
    public array $sent = [];

    public function send(string $to, ?string $toName, string $subject, string $body): void
    {
        $this->sent[] = ['to' => $to, 'toName' => $toName, 'subject' => $subject, 'body' => $body];
    }
}
