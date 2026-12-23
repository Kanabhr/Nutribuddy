@extends('layouts.main')

@section('title', 'Page Not Found | '.config('app.name'))

@section('content')
    <section class="nb-not-found" aria-labelledby="nb-not-found-title">
        <div class="nb-not-found__card">
            <div class="nb-not-found__art" aria-hidden="true">
                <span class="nb-not-found__cloud nb-not-found__cloud--one"></span>
                <span class="nb-not-found__cloud nb-not-found__cloud--two"></span>
                <span class="nb-not-found__number">404</span>
                <span class="nb-not-found__planet"></span>
                <span class="nb-not-found__spark nb-not-found__spark--one">✦</span>
                <span class="nb-not-found__spark nb-not-found__spark--two">✧</span>
            </div>

            <p class="nb-not-found__eyebrow">Looks like a wrong turn</p>
            <h1 id="nb-not-found-title">We couldn’t find that page</h1>
            <p class="nb-not-found__copy">
                The link may be old, or the page may have moved. Let’s get you back to something useful.
            </p>

            <div class="nb-not-found__actions">
                <a class="nb-not-found__button nb-not-found__button--primary" href="{{ route('home') }}">
                    Go to home
                    <span aria-hidden="true">→</span>
                </a>
                <a class="nb-not-found__button nb-not-found__button--secondary" href="{{ route('product') }}">
                    Browse products
                </a>
            </div>
            <p class="nb-not-found__help">If you followed a link from our site, please try again from the home page.</p>
        </div>
    </section>

    <style>
        .nb-not-found {
            min-height: min(760px, calc(100vh - 230px));
            display: grid;
            place-items: center;
            padding: clamp(36px, 7vw, 88px) 20px;
            background:
                radial-gradient(circle at 14% 18%, rgba(255, 213, 107, .24), transparent 24%),
                radial-gradient(circle at 86% 82%, rgba(151, 112, 219, .16), transparent 28%),
                #fffdf9;
        }

        .nb-not-found__card {
            width: min(100%, 680px);
            padding: clamp(26px, 6vw, 58px);
            border: 1px solid #eee7f5;
            border-radius: 30px;
            background: rgba(255, 255, 255, .94);
            box-shadow: 0 24px 70px rgba(61, 39, 91, .09);
            text-align: center;
        }

        .nb-not-found__art {
            position: relative;
            display: grid;
            place-items: center;
            width: min(100%, 390px);
            height: 190px;
            margin: 0 auto 24px;
            overflow: hidden;
        }

        .nb-not-found__number {
            position: relative;
            z-index: 2;
            color: #593091;
            font-family: 'Fredoka', 'Nunito', sans-serif;
            font-size: clamp(76px, 19vw, 132px);
            font-weight: 700;
            letter-spacing: -.09em;
            line-height: 1;
            text-shadow: 0 8px 0 #f3e9ff;
        }

        .nb-not-found__planet {
            position: absolute;
            right: 18%;
            bottom: 24px;
            width: 44px;
            height: 44px;
            border: 5px solid #fff;
            border-radius: 50%;
            background: #ffbd4a;
            box-shadow: 0 4px 16px rgba(124, 81, 38, .18);
        }

        .nb-not-found__cloud {
            position: absolute;
            width: 72px;
            height: 24px;
            border-radius: 20px;
            background: #f0e7fa;
        }

        .nb-not-found__cloud::before,
        .nb-not-found__cloud::after {
            position: absolute;
            bottom: 7px;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: inherit;
            content: '';
        }

        .nb-not-found__cloud::before { left: 10px; }
        .nb-not-found__cloud::after { right: 9px; width: 22px; height: 22px; }
        .nb-not-found__cloud--one { top: 32px; left: 8%; }
        .nb-not-found__cloud--two { right: 5%; bottom: 42px; transform: scale(.75); }

        .nb-not-found__spark {
            position: absolute;
            color: #e49c18;
            font-size: 25px;
        }

        .nb-not-found__spark--one { top: 22px; right: 26%; }
        .nb-not-found__spark--two { bottom: 48px; left: 24%; color: #9a75c5; }

        .nb-not-found__eyebrow {
            margin: 0 0 8px;
            color: #7951a6;
            font-size: .78rem;
            font-weight: 900;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .nb-not-found h1 {
            margin: 0;
            color: #2c2140;
            font-family: 'Fredoka', 'Nunito', sans-serif;
            font-size: clamp(2rem, 5vw, 3rem);
            font-weight: 600;
            line-height: 1.12;
        }

        .nb-not-found__copy {
            max-width: 470px;
            margin: 14px auto 0;
            color: #6c6476;
            font-size: 1rem;
            line-height: 1.7;
        }

        .nb-not-found__actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
            margin-top: 27px;
        }

        .nb-not-found__button {
            display: inline-flex;
            min-height: 48px;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 0 21px;
            border: 1px solid transparent;
            border-radius: 999px;
            font-size: .94rem;
            font-weight: 800;
            text-decoration: none;
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
        }

        .nb-not-found__button:hover { transform: translateY(-2px); }
        .nb-not-found__button:focus-visible { outline: 3px solid #e5bdff; outline-offset: 3px; }
        .nb-not-found__button--primary {
            color: #fff;
            background: #65389b;
            box-shadow: 0 9px 20px rgba(101, 56, 155, .2);
        }
        .nb-not-found__button--primary:hover { background: #512a83; }
        .nb-not-found__button--secondary { color: #563583; border-color: #e7d9f4; background: #fff; }
        .nb-not-found__button--secondary:hover { background: #faf6ff; }

        .nb-not-found__help {
            margin: 22px 0 0;
            color: #898291;
            font-size: .83rem;
            line-height: 1.5;
        }

        @media (max-width: 520px) {
            .nb-not-found { min-height: 520px; padding-inline: 14px; }
            .nb-not-found__card { border-radius: 22px; }
            .nb-not-found__art { height: 150px; }
            .nb-not-found__actions { flex-direction: column; }
            .nb-not-found__button { width: 100%; }
        }

        @media (prefers-reduced-motion: reduce) {
            .nb-not-found__button { transition: none; }
        }
    </style>
@endsection
