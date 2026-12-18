{{-- Printcrafti PDF-ide ühine kujundus: fondid, lehe veerised, must päis, jalus, pealkiri, osapooled, read --}}
        @font-face { font-family: "PC Sans"; font-weight: 400; font-style: normal; src: url("{{ $fonts }}/Roboto-400.ttf") format("truetype"); }
        @font-face { font-family: "PC Sans"; font-weight: 500; font-style: normal; src: url("{{ $fonts }}/Roboto-500.ttf") format("truetype"); }
        @font-face { font-family: "PC Sans"; font-weight: 700; font-style: normal; src: url("{{ $fonts }}/Roboto-700.ttf") format("truetype"); }
        @font-face { font-family: "PC Head"; font-weight: 500; font-style: normal; src: url("{{ $fonts }}/Montserrat-500.ttf") format("truetype"); }
        @font-face { font-family: "PC Head"; font-weight: 600; font-style: normal; src: url("{{ $fonts }}/Montserrat-600.ttf") format("truetype"); }
        @font-face { font-family: "PC Head"; font-weight: 700; font-style: normal; src: url("{{ $fonts }}/Montserrat-700.ttf") format("truetype"); }

        @page { margin: 41mm 18mm 25mm 18mm; }

        * { font-family: "PC Sans", "DejaVu Sans", sans-serif; }
        body { font-size: 9pt; color: #1a1a1a; line-height: 1.4; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 0; text-align: left; }
        p { margin: 0; }
        .head { font-family: "PC Head", "DejaVu Sans", sans-serif; }
        .muted { color: #6b6b6b; }
        .r { text-align: right; }
        .num { text-align: right; white-space: nowrap; }

        /* Pealmine riba igal lehel */
        .band { position: fixed; top: -41mm; left: -18mm; right: -18mm; height: 28mm; background: #000; }
        .band-accent { position: fixed; top: -13mm; left: -18mm; width: 52mm; height: 1.1mm; background: #cbb5f8; }
        .band table { width: 100%; }
        .band td { vertical-align: middle; height: 28mm; }
        .band .logo { padding-left: 18mm; }
        .band .contact { padding-right: 18mm; text-align: right; color: #c2c2c2; font-size: 8pt; line-height: 1.6; }
        .band .contact strong { color: #fff; font-weight: 500; }

        /* Jalus igal lehel */
        .footer { position: fixed; bottom: -16mm; left: 0; right: 0; font-size: 7.5pt; color: #6b6b6b; line-height: 1.55; }
        .footer table { border-top: 0.5pt solid #d6d6d6; }
        .footer td { padding-top: 2.5mm; }
        .footer .name { color: #1a1a1a; font-weight: 500; }

        /* Pealkiri */
        .title { font-size: 25pt; font-weight: 700; letter-spacing: -0.4pt; line-height: 1.1; color: #000; }
        .subject { margin-top: 2mm; font-size: 11pt; color: #3d3d3d; }

        /* Klient ja pakkumise andmed */
        .parties { margin-top: 9mm; }
        .parties td.col { width: 50%; padding-top: 3mm; border-top: 0.8pt solid #000; }
        .parties td.gap { width: 8mm; border-top: none; }
        .label { font-size: 7.5pt; color: #6b6b6b; margin-bottom: 1.6mm; }
        .party-name { font-size: 10.5pt; font-weight: 500; color: #000; margin-bottom: 0.8mm; }
        .meta td { padding: 0.9mm 0; font-size: 9pt; border-top: none; }
        .meta td.label { color: #6b6b6b; font-size: 9pt; }
        .meta td.value { text-align: right; font-weight: 500; color: #000; }
        .meta .number { color: #391f60; }

        /* Read */
        .items { margin-top: 9mm; }
        .items th { background: #f4f0fb; color: #391f60; font-size: 7.5pt; font-weight: 500; padding: 2.4mm 3mm; }
        .items th.num { text-align: right; }
        .items td { padding: 3.4mm 3mm; border-bottom: 0.5pt solid #dedede; font-size: 9.5pt; }
        .items td.idx { color: #9a9a9a; width: 6mm; }
        .items .item { font-weight: 500; color: #000; font-size: 9.5pt; }
        .items td .sub { font-size: 8pt; color: #6b6b6b; margin-top: 0.6mm; }
        .items .sum { font-weight: 500; color: #000; }
