<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Badges du personnel</title>
    <style>
        @page { margin: 0; size: 153.07pt 242.65pt; }
        body  { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #111; }

        .card {
            position: relative;
            width: 153.07pt;
            height: 242.65pt;
            overflow: hidden;
            background: #ffffff;
            page-break-after: always;
        }
        .card.last { page-break-after: auto; }

        /* Trame de fond */
        .trame {
            position: absolute;
            top: 0; left: 0;
            width: 153.07pt;
            height: 242.65pt;
        }

        /* Coins décoratifs */
        .corner-tl {
            position: absolute; top: 0; left: 0;
            width: 0; height: 0;
            border-top: 52pt solid #27ae60;
            border-right: 52pt solid transparent;
        }
        .corner-tr {
            position: absolute; top: 0; right: 0;
            width: 0; height: 0;
            border-top: 72pt solid #1a5f7a;
            border-left: 72pt solid transparent;
        }
        .corner-br {
            position: absolute; bottom: 0; right: 0;
            width: 0; height: 0;
            border-bottom: 48pt solid #1a5f7a;
            border-left: 48pt solid transparent;
        }
        .corner-bl {
            position: absolute; bottom: 0; left: 0;
            width: 0; height: 0;
            border-bottom: 20pt solid #d5f5e3;
            border-right: 20pt solid transparent;
        }

        /* Photo circulaire centrée */
        .photo-wrap {
            position: absolute;
            top: 34pt;
            left: 41.5pt;
            width: 70pt;
            height: 70pt;
            border-radius: 50%;
            border: 3pt solid #ffffff;
            overflow: hidden;
            background: #e8f4f8;
            text-align: center;
        }
        .photo-wrap img {
            width: 70pt;
            height: 70pt;
            object-fit: cover;
        }
        .photo-none {
            font-size: 6pt;
            color: #94a3b8;
            padding-top: 28pt;
            line-height: 1.6;
        }

        /* Fonction — entre photo et nom */
        .fonction {
            position: absolute;
            top: 109pt;
            left: 6pt; right: 6pt;
            text-align: center;
            font-size: 6.5pt;
            color: #64748b;
            font-style: italic;
            letter-spacing: 0.3pt;
        }

        .name {
            position: absolute;
            top: 116pt;
            left: 6pt; right: 6pt;
            text-align: center;
            color: #1a1a2e;
            line-height: 1.3;
        }
        .name-nom {
            font-size: 11pt;
            font-weight: bold;
            display: block;
        }
        .name-prenom {
            font-size: 9pt;
            font-weight: normal;
            display: block;
        }

        /* Bandeau service */
        .dept-banner {
            position: absolute;
            top: 148pt;
            left: 10pt; right: 10pt;
            background: #1a5f7a;
            color: #ffffff;
            text-align: center;
            font-size: 6.5pt;
            font-weight: bold;
            letter-spacing: 0.8pt;
            text-transform: uppercase;
            padding: 4pt 4pt;
            border-radius: 2pt;
        }

        /* Matricule sous le bandeau service */
        .matricule {
            position: absolute;
            top: 164pt;
            left: 6pt; right: 6pt;
            text-align: center;
            font-size: 7.5pt;
            font-weight: bold;
            color: #1a1a2e;
            letter-spacing: 0.5pt;
        }
        .matricule-label {
            font-size: 5.5pt;
            font-weight: normal;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5pt;
        }

        /* Ligne séparatrice */
        .sep-line {
            position: absolute;
            top: 178pt;
            left: 10pt; right: 10pt;
            height: 0.5pt;
            background: #e2e8f0;
        }

        /* Section bas : Logo+organisation à gauche, QR à droite */
        .footer-logo {
            position: absolute;
            top: 183pt;
            left: 10pt;
            width: 88pt;
            text-align: left;
        }
        .footer-logo img {
            height: 36pt;
            display: block;
        }
        .footer-logo .org-main {
            font-size: 8pt;
            font-weight: bold;
            color: #1a5f7a;
            letter-spacing: 1pt;
            margin-top: 2pt;
            line-height: 1.1;
        }
        .footer-logo .org-sub {
            font-size: 3.5pt;
            color: #64748b;
            white-space: nowrap;
            margin-top: 1pt;
        }

        /* QR (droite) */
        .footer-qr {
            position: absolute;
            top: 183pt;
            right: 8pt;
            width: 44pt;
            height: 44pt;
        }
        .footer-qr img {
            width: 44pt;
            height: 44pt;
        }

    </style>
</head>
<body>
@foreach ($cards as $card)
    <div class="card{{ $loop->last ? ' last' : '' }}">
        {{-- Trame de fond : lignes diagonales sur toute la carte --}}
        <div class="trame">
            <svg width="153.07pt" height="242.65pt" viewBox="0 0 153.07 242.65" xmlns="http://www.w3.org/2000/svg">
                <!-- Fond blanc -->
                <rect x="0" y="0" width="153.07" height="242.65" fill="#ffffff"/>

                <!-- Lignes diagonales couvrant toute la carte (espacement 10pt) -->
                <line x1="-242" y1="242"  x2="242"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-232" y1="242"  x2="252"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-222" y1="242"  x2="262"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-212" y1="242"  x2="272"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-202" y1="242"  x2="282"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-192" y1="242"  x2="292"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-182" y1="242"  x2="302"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-172" y1="242"  x2="312"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-162" y1="242"  x2="322"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-152" y1="242"  x2="332"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-142" y1="242"  x2="342"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-132" y1="242"  x2="352"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-122" y1="242"  x2="362"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-112" y1="242"  x2="372"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-102" y1="242"  x2="382"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-92"  y1="242"  x2="392"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-82"  y1="242"  x2="402"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-72"  y1="242"  x2="412"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-62"  y1="242"  x2="422"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-52"  y1="242"  x2="432"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-42"  y1="242"  x2="442"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-32"  y1="242"  x2="452"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-22"  y1="242"  x2="462"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-12"  y1="242"  x2="472"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="-2"   y1="242"  x2="482"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="8"    y1="242"  x2="492"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="18"   y1="242"  x2="502"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="28"   y1="242"  x2="512"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="38"   y1="242"  x2="522"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>
                <line x1="48"   y1="242"  x2="532"  y2="-242" stroke="#1a5f7a" stroke-width="0.4" stroke-opacity="0.09"/>

                <!-- Voile blanc semi-transparent pour adoucir les lignes -->
                <rect x="0" y="0" width="153.07" height="242.65" fill="#ffffff" fill-opacity="0.72"/>

                <!-- Séparateur entre zone photo et zone infos -->
                <rect x="0" y="130" width="153.07" height="2.5" fill="#1a5f7a" fill-opacity="0.20"/>
            </svg>
        </div>

        {{-- Coins décoratifs --}}
        <div class="corner-tl"></div>
        <div class="corner-tr"></div>
        <div class="corner-br"></div>
        <div class="corner-bl"></div>

        {{-- Photo circulaire --}}
        <div class="photo-wrap">
            @if ($card['photo'])
                <img src="{{ $card['photo'] }}" alt="">
            @else
                <div class="photo-none">Photo<br>3 × 4</div>
            @endif
        </div>

        {{-- Fonction entre photo et nom --}}
        <div class="fonction">{{ $card['employee']->position ?: '—' }}</div>

        {{-- Nom (ligne 1) + Prénom (ligne 2) --}}
        <div class="name">
            <span class="name-nom">{{ mb_strtoupper($card['employee']->nom) }}</span>
            <span class="name-prenom">{{ $card['employee']->prenom }}</span>
        </div>

        {{-- Bandeau service --}}
        <div class="dept-banner" style="background:{{ $card['color'] }};">
            {{ mb_strtoupper($card['employee']->department?->name ?? 'OMIT') }}
        </div>

        {{-- Matricule sous le service --}}
        <div class="matricule">
            <span class="matricule-label">Matricule : </span>{{ $card['employee']->matricule }}
        </div>

        {{-- Séparateur --}}
        <div class="sep-line"></div>

        {{-- Logo + organisation (gauche, empilés) --}}
        <div class="footer-logo">
            <img src="{{ $logo }}" alt="">
            <div class="org-main">OMIT</div>
            <div class="org-sub">Organisation Médicale Interentreprise de Toliara</div>
        </div>

        {{-- QR code (droite) --}}
        <div class="footer-qr">
            <img src="{{ $card['qr'] }}" alt="">
        </div>

    </div>
@endforeach
</body>
</html>
