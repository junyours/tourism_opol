@component('mail::message')
# {{ $reminderType ? "It's Almost Time!" : "You're All Set!" }}

Hi {{ $touristName }},

@if($reminderType === 'day_before')
Just a reminder — **{{ $event->name }}** is happening tomorrow, {{ $event->start_date->format('F j, Y') }}!
@elseif($reminderType === 'event_day')
**{{ $event->name }}** is happening today, {{ $event->start_date->format('F j, Y') }}!
@else
You'll be notified before **{{ $event->name }}** begins.
@endif

@component('mail::panel')
**{{ $event->name }}**
📅 {{ $event->start_date->format('F j, Y') }}
@if(!$event->start_date->isSameDay($event->end_date))
– {{ $event->end_date->format('F j, Y') }}
@endif
{{ $event->start_date->format('g:i A') }}
@if($event->location)

📍 {{ $event->location }}@if($event->venue) — {{ $event->venue }}@endif
@endif
@endcomponent

@if($reminderType)
Don't forget to look for the QR poster at the event to check in!
@endif

@component('mail::button', ['url' => url('/')])
Visit Wonderful Opol
@endcomponent

Thanks,<br>
Opol Tourism Office
@endcomponent