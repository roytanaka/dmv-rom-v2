{{--
    Maintenance page (#1155): the 503 page for `artisan down` and for any abort(503).

    scripts/deploy.sh runs `artisan down --render="errors::503"` around the staging reseed and
    pending production migrations. That renders this view once and saves the HTML, which
    public/index.php serves before the framework boots. So the page must stand alone: no
    @vite, no @routes, no session, inline styles, and the logo inlined from resources/images
    (the build's hashed asset names change from deploy to deploy). The visitor's locale isn't
    known when the page is rendered, so it shows English, then French. The colours copy the
    app's --foreground and --muted-foreground tokens (resources/css/app.css).

    Today the deploy rsyncs and runs composer before it goes down, so those steps are not
    covered by this page; atomic releases (#1090) address that.
--}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('maintenance.title', [], 'en') }} · {{ __('maintenance.title', [], 'fr') }}</title>
        <style>
            *, *::before, *::after { box-sizing: border-box; }
            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 2rem 1.25rem;
                background: #ffffff;
                color: #1a1a1a;
                font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
                line-height: 1.5;
            }
            main { width: 100%; max-width: 34rem; }
            .logo { display: block; width: 12rem; margin-bottom: 2.5rem; }
            .logo svg { display: block; width: 100%; height: auto; }
            section + section { margin-top: 2rem; padding-top: 2rem; border-top: 1px solid #e5e5e5; }
            h1 { margin: 0 0 .5rem; font-size: 1.5rem; line-height: 1.25; font-weight: 600; }
            p { margin: 0; color: #686868; }
            .button {
                display: inline-flex;
                align-items: center;
                height: 2.5rem;
                margin-top: 2.5rem;
                padding: 0 1rem;
                background: #000000;
                color: #ffffff;
                border-radius: 0;
                font-size: .875rem;
                font-weight: 500;
                text-decoration: none;
            }
            .button:focus-visible { outline: 2px solid #000000; outline-offset: 3px; }
        </style>
    </head>
    <body>
        <main>
            <div class="logo" role="img" aria-label="{{ __('institutional.department', [], 'en') }}">
                {!! file_get_contents(resource_path('images/brand/romdmv-logo-black.svg')) !!}
            </div>

            <section>
                <h1>{{ __('maintenance.heading', [], 'en') }}</h1>
                <p>{{ __('maintenance.body', [], 'en') }}</p>
            </section>

            <section lang="fr">
                <h1>{{ __('maintenance.heading', [], 'fr') }}</h1>
                <p>{{ __('maintenance.body', [], 'fr') }}</p>
            </section>

            {{-- An empty href reloads the page. --}}
            <a class="button" href="">{{ __('maintenance.reload', [], 'en') }} · <span lang="fr">{{ __('maintenance.reload', [], 'fr') }}</span></a>
        </main>
    </body>
</html>
