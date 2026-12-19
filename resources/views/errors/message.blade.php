{{--
    The body of the 403, 404 and 500 pages (#1183): the error number line, the English and
    French copy from lang/{en,fr}/errors.php under `$copy`, and the Dashboard button. The 500
    page adds Try again first and shows Dashboard outlined (`$tryAgain`).
--}}
@extends('errors::layout')

@section('title', __("errors.$copy.heading", [], 'en').' · '.__("errors.$copy.heading", [], 'fr'))

@section('code')
    {{ __('errors.code', ['code' => $code], 'en') }} <span aria-hidden="true">·</span> <span lang="fr">{{ __('errors.code', ['code' => $code], 'fr') }}</span>
@endsection

@section('content')
    <section>
        <h1>{{ __("errors.$copy.heading", [], 'en') }}</h1>
        <p>{{ __("errors.$copy.body", [], 'en') }}</p>
    </section>

    <section lang="fr">
        <h1>{{ __("errors.$copy.heading", [], 'fr') }}</h1>
        <p>{{ __("errors.$copy.body", [], 'fr') }}</p>
    </section>
@endsection

@section('actions')
    @if ($tryAgain ?? false)
        {{-- An empty href reloads the page. --}}
        <a class="button" href="">{{ __('errors.try_again', [], 'en') }} <span aria-hidden="true">·</span> <span lang="fr">{{ __('errors.try_again', [], 'fr') }}</span></a>
    @endif
    {{-- The site root sends a signed-in Member to the Dashboard and a guest to sign-in. --}}
    <a @class(['button', 'outline' => $tryAgain ?? false]) href="{{ route('home') }}">{{ __('errors.dashboard', [], 'en') }} <span aria-hidden="true">·</span> <span lang="fr">{{ __('errors.dashboard', [], 'fr') }}</span></a>
@endsection
