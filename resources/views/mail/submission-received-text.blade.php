{{-- Plain text: printed raw on purpose, since HTML escaping would turn a link's & into &amp; and break it. --}}
@php($from = $submission->senderLabel())
@if ($submission->rehearsal)
Rehearsal message. You pressed Send again on the rehearsal, so it came to you. In real use, Send again delivers the message to the address that refused it, once that inbox works.

@endif
{!! $submission->form->name !!}@if ($submission->sourcePage()) | {!! $submission->sourcePage() !!}@endif


{!! $from ? 'New message from '.$from : 'New message on '.$submission->form->name !!}

@include('mail.partials.fields-text', ['fields' => $submission->mailAnswers()])
@if ($submission->replyToAddress())

Press Reply to answer {!! $submission->replyToAddress() !!}.
@endif

All messages for this form: {!! route('forms.show', $submission->form) !!}
@unless ($submission->rehearsal)
Spam? Block this sender: {!! $submission->blockUrl() !!}
@endunless

--
@if ($submission->rehearsal)
Removed from FormHaven once this email is sent.
@elseif ($submission->form->store_submissions)
{!! \App\Support\Operator::storedInEu() ? 'Stored in the EU, deleted' : 'Deleted' !!} after {!! $submission->form->retention_days !!} days.
@else
Not kept: deleted from FormHaven once this email is sent.
@endif
