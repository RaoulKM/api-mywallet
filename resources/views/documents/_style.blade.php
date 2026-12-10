<style>
    @page { margin: 26px 38px 64px 38px; }
    * { box-sizing: border-box; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.45; color: #1A2B22; }
    .serif { font-family: "DejaVu Serif", serif; }

    /* faint logo watermark behind every page */
    .watermark { position: fixed; top: 300px; left: 0; right: 0; text-align: center; z-index: -1; }
    .watermark img { width: 330px; opacity: .045; }

    /* fixed footer */
    .pfoot { position: fixed; bottom: -44px; left: 0; right: 0; height: 34px; border-top: 1px solid #DCE5DF; padding-top: 7px; font-size: 8px; color: #7A8A81; }
    .pfoot td { padding: 0; border: 0; vertical-align: top; }
    .pfoot .brandline { color: #0D5C3A; font-weight: bold; letter-spacing: .6px; }

    /* header: centered logos */
    .logos { width: auto; margin: 0 auto; border-collapse: collapse; }
    .logos td { vertical-align: middle; text-align: center; padding: 0 16px; border: 0; }
    .logos .sep { width: 1px; padding: 0; border-left: 1px solid #CBD8D0; height: 38px; }
    .logos .wm { font-family: "DejaVu Serif", serif; font-size: 19px; font-weight: bold; color: #062F1E; }
    .logos .wm span { color: #C9971A; }
    .logos .ft { font-family: "DejaVu Serif", serif; font-size: 16px; letter-spacing: 3.5px; color: #0D5C3A; font-weight: bold; }
    .rule { height: 2px; background: #E9B526; width: 54px; margin: 12px auto 0; }
    .doc-head { text-align: center; margin: 12px 0 18px; }
    .kicker { font-size: 8px; letter-spacing: 2.2px; text-transform: uppercase; color: #9A7414; font-weight: bold; }
    .doc-title { font-family: "DejaVu Serif", serif; font-size: 21px; color: #062F1E; font-weight: bold; margin-top: 4px; }
    .doc-sub { font-size: 9px; color: #6B7B72; margin-top: 3px; }

    /* dark hero panel */
    .hero { width: 100%; border-collapse: separate; background: #062F1E; border-radius: 10px; }
    .hero td { padding: 18px 22px; border: 0; color: #FFFFFF; vertical-align: middle; }
    .hero .lbl { font-size: 8.5px; letter-spacing: 1.4px; text-transform: uppercase; color: #A9C7B6; }
    .hero .big { font-family: "DejaVu Serif", serif; font-size: 27px; font-weight: bold; color: #FFFFFF; margin-top: 3px; }
    .hero .cur { font-size: 12px; color: #E9B526; font-weight: bold; }
    .hero .meta { font-size: 9px; color: #CFE0D6; margin-top: 6px; }
    .hero .right { text-align: right; }

    /* section titles */
    .sec { margin: 20px 0 6px; font-size: 8.5px; letter-spacing: 1.8px; text-transform: uppercase; color: #0D5C3A; font-weight: bold; border-bottom: 1px solid #DCE5DF; padding-bottom: 5px; }

    /* status pills */
    .badge { display: inline-block; padding: 3px 10px; border-radius: 9px; font-size: 8.5px; font-weight: bold; letter-spacing: .3px; }
    .ok { background: #DCF3E5; color: #0B5A37; } .ko { background: #FBE1DE; color: #A32116; }
    .wait { background: #FCF1CF; color: #765600; } .grey { background: #E9ECEA; color: #4A5650; } .blue { background: #DDE9FA; color: #1E4C8F; }
    .hero .badge.ok { background: #1E7A4E; color: #FFFFFF; } .hero .badge.ko { background: #B42318; color: #FFFFFF; }
    .hero .badge.wait { background: #E9B526; color: #3D2C00; } .hero .badge.blue { background: #2F64B8; color: #FFFFFF; } .hero .badge.grey { background: #5D6B64; color: #FFFFFF; }

    /* key/value rows */
    table { width: 100%; border-collapse: collapse; }
    .kv td { padding: 7px 2px; border-bottom: 1px solid #EDF1EE; vertical-align: top; }
    .kv td.k { color: #6B7B72; width: 40%; }
    .kv td.v { color: #1A2B22; text-align: right; }
    .kv tr.total td { border-top: 1.5px solid #062F1E; border-bottom: 0; font-weight: bold; color: #062F1E; padding-top: 9px; }

    /* parties (transfer) */
    .parties td { padding: 0; border: 0; vertical-align: top; }
    .parties td.arrow { width: 8%; text-align: center; vertical-align: middle; }
    .arrow-dot { width: 26px; height: 26px; line-height: 24px; margin: 0 auto; border-radius: 13px; background: #E9B526; color: #062F1E; font-size: 15px; font-weight: bold; text-align: center; }
    .party { border: 1px solid #DCE5DF; border-radius: 8px; padding: 10px 12px; background: #FAFCFB; }
    .party .pl { font-size: 8px; letter-spacing: 1.4px; text-transform: uppercase; color: #9A7414; font-weight: bold; }
    .party .pn { font-family: "DejaVu Serif", serif; font-size: 12px; font-weight: bold; color: #062F1E; margin-top: 3px; }
    .party .pp { font-size: 9.5px; color: #4F5F56; margin-top: 1px; }

    /* tiles (statement / report) */
    .tiles { border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px; width: 100%; }
    .tile { border: 1px solid #DCE5DF; border-radius: 8px; padding: 11px 12px; background: #FFFFFF; vertical-align: top; }
    .tile.dark { background: #062F1E; border-color: #062F1E; }
    .tile .tl { font-size: 7.5px; letter-spacing: 1.3px; text-transform: uppercase; color: #6B7B72; }
    .tile.dark .tl { color: #A9C7B6; }
    .tile .tv { white-space: nowrap; font-family: "DejaVu Serif", serif; font-size: 14px; font-weight: bold; color: #062F1E; margin-top: 4px; }
    .tile.dark .tv { color: #FFFFFF; }
    .tile .ts { font-size: 8px; color: #7A8A81; margin-top: 2px; }
    .tile.dark .ts { color: #E9B526; }

    /* data table */
    .grid th { background: #062F1E; color: #FFFFFF; font-size: 8px; letter-spacing: .8px; text-transform: uppercase; text-align: left; padding: 7px 8px; font-weight: bold; }
    .grid th.num, .grid td.num { text-align: right; }
    .grid td { padding: 7px 8px; border-bottom: 1px solid #EDF1EE; vertical-align: middle; }
    .grid tr.z td { background: #F7FAF8; }
    .num { text-align: right; }
    .in { color: #0B6B3F; font-weight: bold; } .out { color: #1A2B22; }
    .muted { color: #7A8A81; font-size: 8.5px; }

    /* progress bar (report) */
    .bar { height: 6px; background: #E6EEE9; border-radius: 3px; }
    .bar span { display: block; height: 6px; background: #0D5C3A; border-radius: 3px; }

    .note { margin-top: 18px; background: #F4F8F5; border-radius: 8px; padding: 10px 12px; font-size: 8.5px; color: #55655C; }
</style>
