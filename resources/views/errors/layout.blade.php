{{--
    Shared look of the branded error pages: 403, 404, 500 (#1183) and the maintenance page,
    503 (#1155). Each page sets a `title`, its English and French `content`, its `actions`,
    and optionally a `code` line.

    These pages must render when nothing else does: a 500 can come from a broken build or a
    failed boot, and `artisan down --render="errors::503"` saves the 503 HTML once and
    public/index.php serves it before the framework boots. So: no @vite, no @routes, no
    session, inline styles, and the logo inlined from resources/images (the build's hashed
    asset names change from deploy to deploy). The visitor's locale may not be known (a 404
    can be raised before it is set, and the 503 is rendered ahead of time), so every page
    shows English, then French. The colours copy the app's --foreground and
    --muted-foreground tokens (resources/css/app.css); the buttons copy the app's Button.
--}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title')</title>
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
            .code { margin: 0 0 .75rem; font-size: .875rem; color: #686868; }
            section + section { margin-top: 2rem; padding-top: 2rem; border-top: 1px solid #e5e5e5; }
            h1 { margin: 0 0 .5rem; font-size: 1.5rem; line-height: 1.25; font-weight: 600; }
            p { margin: 0; color: #686868; }
            .actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 2.5rem; }
            .button {
                display: inline-flex;
                align-items: center;
                gap: .4em;
                min-height: 2.5rem;
                padding: .5rem 1rem;
                background: #000000;
                color: #ffffff;
                border: 1px solid #000000;
                border-radius: 0;
                font-size: .875rem;
                font-weight: 500;
                text-decoration: none;
            }
            .button.outline { background: #ffffff; color: #000000; }
            .button:focus-visible { outline: 2px solid #000000; outline-offset: 3px; }
        </style>
    </head>
    <body>
        <main>
            <div class="logo" role="img" aria-label="{{ __('institutional.department', [], 'en') }}">
                {!! file_get_contents(resource_path('images/brand/romdmv-logo-black.svg')) !!}
            </div>

            @hasSection('code')
                <p class="code">@yield('code')</p>
            @endif

            @yield('content')

            <div class="actions">
                @yield('actions')
            </div>
        </main>
    </body>
</html>
