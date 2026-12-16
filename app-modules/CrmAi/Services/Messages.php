<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\Activities;
use AppModules\Crm\Support\Options;
use AppModules\CrmEngage\Services\Engage;

/**
 * "Write a message" on the Contact panel: a WhatsApp or e-mail draft for a lead or account contact, for a purpose
 * (follow up, after a meeting, proposal...). The AI gets the client's need, when they were last in touch and how, and the
 * points the person types - never the internal notes (activity summaries, next steps). The person reads and edits it,
 * then it opens in WhatsApp / their mail app - nothing is sent from here. Without AI: a ready text per purpose with the
 * record's fields filled in (English).
 */
class Messages
{
    public const PURPOSES = [
        'follow_up' => 'Follow up',
        'after_meeting' => 'Thank you after a meeting',
        'proposal' => 'Send the proposal / quote',
        'meeting' => 'Ask for a meeting',
        'details' => 'Ask for details / inputs',
        're_engage' => 'Re-connect (gone quiet)',
        'thanks_order' => 'Thank you for the order',
    ];

    public const LANGUAGES = ['en' => 'English', 'te' => 'Telugu', 'hi' => 'Hindi'];

    /** @return array{subject: string, body: string, mode: string, note: ?string} */
    public static function draft(string $type, object $record, string $to, string $channel, string $purpose, string $points, string $lang): array
    {
        $ctx = Engage::context($type, $record);
        $ctx['first_name'] = $to !== '' ? explode(' ', $to)[0] : ($ctx['first_name'] ?: 'Sir / Madam');
        $ai = Ai::make();
        $why = $ai->why('draft');
        if ($why === null) {
            try {
                return self::draftAi($ai, $type, $record, $ctx, $to, $channel, $purpose, $points, $lang);
            } catch (\RuntimeException $e) {
                $why = Ai::FAILED;
            }
        }
        {
            [$subject, $body] = self::plain($purpose, $ctx);
            if (trim($points) !== '') {
                $body .= "\n\n" . trim($points);
            }
            $body .= "\n\n" . self::signOff($ctx, $channel);

            return ['subject' => $subject, 'body' => $body, 'mode' => 'basic', 'note' => $why];
        }
    }

    private static function draftAi(Ai $ai, string $type, object $record, array $ctx, string $to, string $channel, string $purpose, string $points, string $lang): array
    {
        $history = Activities::for($type, (int) ($type === 'lead' ? $record->id : $record->user_id), 5)
            ->filter(fn ($a) => $a->type !== 'note')
            ->map(fn ($a) => substr((string) $a->happened_at, 0, 10) . ' ' . (Options::label('activity_type', $a->type) ?? $a->type))->implode(', ');
        $facts = array_filter([
            'Client company' => $ctx['company'] ?? null, 'Writing to' => $to ?: ($ctx['name'] ?? null), 'Service' => $ctx['service_line'] ?? null,
            'What they need' => $type === 'lead' ? mb_substr((string) ($record->description ?? ''), 0, 600) : null,
            'Last contacts (date and kind)' => $history ?: null,
            'Points to include' => trim($points) ?: null,
        ]);

        $instructions = 'You write a short business ' . ($channel === 'whatsapp' ? 'WhatsApp message' : 'e-mail') . ' for a salesperson of '
            . ($ctx['my_company'] ?? 'our company') . ' (GIS, survey, CAD / BIM, engineering and software services) to a client. '
            . 'Purpose: ' . self::PURPOSES[$purpose] . '. Language: ' . self::LANGUAGES[$lang] . ' (keep company names, product names and numbers as they are). '
            . 'Polite, warm, specific to the facts given, no hype, no made-up facts, prices or dates. The client reads this: leave out anything that reads as our own remark about them '
            . '(their budget, chances, competitors, people). '
            . ($channel === 'whatsapp' ? 'At most 70 words, no subject line, one greeting line, no signature block beyond the name. ' : 'At most 150 words, a clear subject line, greeting "Dear <first name>,", short paragraphs. ')
            . 'End with the sender: ' . ($ctx['my_name'] ?? '') . ', ' . ($ctx['my_company'] ?? '') . ($channel === 'email' && !empty($ctx['my_phone']) ? ', ' . $ctx['my_phone'] : '') . '. '
            . 'Return subject (empty for WhatsApp) and body.';
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['subject', 'body'], 'properties' => ['subject' => ['type' => 'string'], 'body' => ['type' => 'string']]];
        $text = collect($facts)->map(fn ($v, $k) => $k . ': ' . $v)->implode("\n");
        $d = $ai->json('draft', $instructions, $text, $schema, null, 1500);

        return ['subject' => mb_substr(trim((string) ($d['subject'] ?? '')), 0, 191), 'body' => mb_substr(trim((string) ($d['body'] ?? '')), 0, 4000), 'mode' => 'ai', 'note' => null];
    }

    /** @return array{0: string, 1: string} subject, body (no AI) */
    public static function plain(string $purpose, array $c): array
    {
        $name = $c['first_name'] ?? '';
        $co = $c['company'] ?? '';
        $line = ($c['service_line'] ?? '') && ($c['service_line'] ?? '') !== 'our' ? $c['service_line'] : 'project';
        $me = $c['my_company'] ?? '';

        return match ($purpose) {
            'after_meeting' => ["Thank you for the meeting - $me", "Dear $name,\n\nThank you for your time today. It was good to understand $co's $line requirement. We will share the next steps as discussed shortly."],
            'proposal' => ["Our proposal for $co - $me", "Dear $name,\n\nPlease find our proposal for your $line requirement. Happy to walk you through it and answer any questions."],
            'meeting' => ["Meeting request - $me", "Dear $name,\n\nWe would like to meet to understand your $line plans and show how we can help. Could you share a convenient date and time this week or next?"],
            'details' => ["Details needed for your $line requirement", "Dear $name,\n\nTo prepare an accurate proposal, could you please share the scope, quantities, sample / input data and the expected timeline?"],
            're_engage' => ["Checking in - $me", "Dear $name,\n\nIt has been a while since we last spoke. Is the $line requirement at $co still active? We would be glad to help whenever the timing is right."],
            'thanks_order' => ["Thank you for the order - $me", "Dear $name,\n\nThank you for placing your order with us. Our team will be in touch with the kick-off plan and the contacts for the project."],
            default => ["Following up - $me", "Dear $name,\n\nFollowing up on our last conversation about your $line requirement. Please let me know a good time to connect."],
        };
    }

    private static function signOff(array $c, string $channel): string
    {
        return $channel === 'whatsapp' ? trim(($c['my_name'] ?? '') . ', ' . ($c['my_company'] ?? ''), ', ')
            : "Regards,\n" . trim(implode("\n", array_filter([$c['my_name'] ?? null, $c['my_company'] ?? null, $c['my_phone'] ?? null])));
    }
}
