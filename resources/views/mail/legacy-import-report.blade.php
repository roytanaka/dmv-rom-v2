{{-- The Legacy import's report to the Support-operator (spec #1114). Rendered in their locale. --}}
{{-- Problem lines quote Legacy data and go through MarkdownText::inert(), so markdown shows as text. --}}
@use('App\Support\Mail\MarkdownText')
@component('mail::message')
# {{ $heading }}

{{ $intro }}

@if ($counts !== [])
## {{ __('legacy_import.mail.changes') }}

<x-mail::table>
| {{ __('legacy_import.mail.table') }} | {{ __('legacy_import.mail.inserted') }} | {{ __('legacy_import.mail.updated') }} | {{ __('legacy_import.mail.deleted') }} | {{ __('legacy_import.mail.unchanged') }} |
| :-- | --: | --: | --: | --: |
@foreach ($counts as $table => $count)
| {!! MarkdownText::inert($table) !!} | {{ $count['inserted'] }} | {{ $count['updated'] }} | {{ $count['deleted'] }} | {{ $count['unchanged'] }} |
@endforeach
</x-mail::table>
@endif

## {{ __('legacy_import.mail.problems') }}

@foreach ($problems as $problem)
- **{{ $problem['level'] === 'error' ? __('legacy_import.mail.level.error') : __('legacy_import.mail.level.warning') }}** [{!! MarkdownText::inert($problem['area']) !!}] {!! MarkdownText::inert($problem['message']) !!}
@endforeach
@endcomponent
