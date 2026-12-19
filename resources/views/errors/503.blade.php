{{--
    Maintenance page (#1155): the 503 page for `artisan down` and for any abort(503).

    scripts/deploy.sh runs `artisan down --render="errors::503"` around the staging reseed and
    pending production migrations. That renders this view once and saves the HTML, which
    public/index.php serves before the framework boots, so the page must stand alone (see
    errors/layout.blade.php; the layout renders into the one saved document).

    Today the deploy rsyncs and runs composer before it goes down, so those steps are not
    covered by this page; atomic releases (#1090) address that.
--}}
@extends('errors::layout')

@section('title', __('maintenance.title', [], 'en').' · '.__('maintenance.title', [], 'fr'))

@section('content')
    <section>
        <h1>{{ __('maintenance.heading', [], 'en') }}</h1>
        <p>{{ __('maintenance.body', [], 'en') }}</p>
    </section>

    <section lang="fr">
        <h1>{{ __('maintenance.heading', [], 'fr') }}</h1>
        <p>{{ __('maintenance.body', [], 'fr') }}</p>
    </section>
@endsection

@section('actions')
    {{-- An empty href reloads the page. --}}
    <a class="button" href="">{{ __('maintenance.reload', [], 'en') }} <span aria-hidden="true">·</span> <span lang="fr">{{ __('maintenance.reload', [], 'fr') }}</span></a>
@endsection
