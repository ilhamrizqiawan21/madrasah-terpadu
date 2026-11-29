/**
 * Latar ilustrasi layar gerbang: langit, masjid, gedung madrasah, pepohonan.
 * Digambar sebagai SVG lokal (tanpa berkas gambar) agar ringan dan tajam di
 * layar besar. Awan dan daun bergerak pelan; mati bila pengguna memilih
 * "kurangi gerak".
 */
export function GateScenery() {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 1600 900"
            preserveAspectRatio="xMidYMax slice"
            className="absolute inset-0 size-full"
        >
            <defs>
                <linearGradient id="gs-sky" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor="#bfe3f2" />
                    <stop offset="0.55" stopColor="#e6f3f4" />
                    <stop offset="1" stopColor="#f7f0de" />
                </linearGradient>
                <radialGradient id="gs-sun" cx="0.5" cy="0.5" r="0.5">
                    <stop offset="0" stopColor="#fff7d6" stopOpacity="0.95" />
                    <stop offset="1" stopColor="#fff7d6" stopOpacity="0" />
                </radialGradient>
                <linearGradient id="gs-dome" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stopColor="#3f9a72" />
                    <stop offset="1" stopColor="#1f5f45" />
                </linearGradient>
                <linearGradient id="gs-wall" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor="#fffaf0" />
                    <stop offset="1" stopColor="#efe4cc" />
                </linearGradient>
                <linearGradient id="gs-ground" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor="#8fc27a" />
                    <stop offset="1" stopColor="#5e9a55" />
                </linearGradient>
                <pattern
                    id="gs-star"
                    width="56"
                    height="56"
                    patternUnits="userSpaceOnUse"
                >
                    <path
                        d="M28 6 L34 22 L50 28 L34 34 L28 50 L22 34 L6 28 L22 22 Z"
                        fill="none"
                        stroke="#c9a85a"
                        strokeWidth="1.4"
                        opacity="0.55"
                    />
                    <rect
                        x="19"
                        y="19"
                        width="18"
                        height="18"
                        transform="rotate(45 28 28)"
                        fill="none"
                        stroke="#1f5f45"
                        strokeWidth="1"
                        opacity="0.35"
                    />
                </pattern>
            </defs>

            {/* Langit */}
            <rect width="1600" height="900" fill="url(#gs-sky)" />
            <circle cx="1180" cy="210" r="220" fill="url(#gs-sun)" />

            {/* Awan */}
            <g fill="#ffffff" className="gate-drift" opacity="0.85">
                <ellipse cx="300" cy="170" rx="120" ry="34" />
                <ellipse cx="370" cy="150" rx="80" ry="40" />
                <ellipse cx="240" cy="160" rx="60" ry="28" />
            </g>
            <g
                fill="#ffffff"
                className="gate-drift gate-drift-slow"
                opacity="0.75"
            >
                <ellipse cx="1050" cy="120" rx="140" ry="30" />
                <ellipse cx="1120" cy="100" rx="90" ry="38" />
            </g>

            {/* Bukit jauh */}
            <path
                d="M0 640 C 220 560 420 600 620 580 C 860 556 1060 610 1280 570 C 1420 546 1520 560 1600 580 L1600 900 L0 900 Z"
                fill="#b9d9b0"
            />

            {/* Masjid (kiri) */}
            <g>
                {/* menara kiri */}
                <rect
                    x="96"
                    y="300"
                    width="44"
                    height="420"
                    fill="url(#gs-wall)"
                />
                <rect x="88" y="420" width="60" height="14" fill="#d8c79c" />
                <rect x="88" y="560" width="60" height="14" fill="#d8c79c" />
                <path d="M92 300 Q118 240 144 300 Z" fill="url(#gs-dome)" />
                <rect x="116" y="214" width="4" height="34" fill="#c9a85a" />
                <path
                    d="M126 206 a12 12 0 1 1 -10 -16 a9 9 0 1 0 10 16 Z"
                    fill="#c9a85a"
                />
                {/* badan masjid */}
                <rect
                    x="150"
                    y="520"
                    width="470"
                    height="200"
                    fill="url(#gs-wall)"
                />
                <rect x="150" y="510" width="470" height="16" fill="#d8c79c" />
                {/* kubah utama */}
                <path
                    d="M230 520 Q230 330 385 320 Q540 330 540 520 Z"
                    fill="url(#gs-dome)"
                />
                <path
                    d="M262 470 Q300 380 385 360"
                    stroke="#7cc49f"
                    strokeWidth="8"
                    fill="none"
                    opacity="0.5"
                    strokeLinecap="round"
                />
                <rect x="210" y="508" width="350" height="16" fill="#c9a85a" />
                <rect x="382" y="262" width="6" height="60" fill="#c9a85a" />
                <path
                    d="M396 252 a18 18 0 1 1 -14 -24 a13 13 0 1 0 14 24 Z"
                    fill="#c9a85a"
                />
                {/* kubah kecil */}
                <path
                    d="M160 520 Q160 450 205 446 Q250 450 250 520 Z"
                    fill="url(#gs-dome)"
                />
                <path
                    d="M520 520 Q520 450 565 446 Q610 450 610 520 Z"
                    fill="url(#gs-dome)"
                />
                {/* jendela lengkung */}
                {[190, 260, 330, 400, 470, 540].map((x) => (
                    <path
                        key={x}
                        d={`M${x} 700 L${x} 600 Q${x + 20} 566 ${x + 40} 600 L${x + 40} 700 Z`}
                        fill="#2f6f57"
                        opacity="0.85"
                    />
                ))}
                {/* menara kanan */}
                <rect
                    x="630"
                    y="360"
                    width="38"
                    height="360"
                    fill="url(#gs-wall)"
                />
                <rect x="623" y="470" width="52" height="12" fill="#d8c79c" />
                <path d="M626 360 Q649 306 672 360 Z" fill="url(#gs-dome)" />
                <rect x="647" y="282" width="4" height="30" fill="#c9a85a" />
            </g>

            {/* Gedung madrasah (kanan) */}
            <g>
                <rect
                    x="1030"
                    y="470"
                    width="560"
                    height="250"
                    fill="url(#gs-wall)"
                />
                <rect x="1020" y="456" width="580" height="20" fill="#2f6f57" />
                <rect
                    x="1180"
                    y="390"
                    width="250"
                    height="80"
                    fill="url(#gs-wall)"
                />
                <path d="M1170 392 L1305 330 L1440 392 Z" fill="#2f6f57" />
                <circle
                    cx="1305"
                    cy="425"
                    r="22"
                    fill="#c9a85a"
                    opacity="0.8"
                />
                {[0, 1].map((row) =>
                    [1060, 1130, 1200, 1270, 1340, 1410, 1480, 1540].map(
                        (x) => (
                            <path
                                key={`${row}-${x}`}
                                d={`M${x} ${560 + row * 90} L${x} ${520 + row * 90} Q${x + 18} ${496 + row * 90} ${x + 36} ${520 + row * 90} L${x + 36} ${560 + row * 90} Z`}
                                fill="#7fb7c9"
                                stroke="#d8c79c"
                                strokeWidth="3"
                            />
                        ),
                    ),
                )}
                <path
                    d="M1278 720 L1278 650 Q1305 620 1332 650 L1332 720 Z"
                    fill="#2f6f57"
                />
            </g>

            {/* Tanah & jalan */}
            <path
                d="M0 700 C 300 680 600 720 800 712 C 1050 702 1300 690 1600 704 L1600 900 L0 900 Z"
                fill="url(#gs-ground)"
            />
            <path
                d="M700 900 C 740 820 770 760 800 712 C 830 760 860 820 900 900 Z"
                fill="#efe4cc"
                opacity="0.9"
            />

            {/* Pepohonan */}
            {[
                { x: 40, s: 1.2 },
                { x: 720, s: 0.8 },
                { x: 960, s: 1 },
                { x: 1560, s: 1.15 },
            ].map(({ x, s }) => (
                <g key={x} transform={`translate(${x} ${720}) scale(${s})`}>
                    <rect
                        x="-7"
                        y="-110"
                        width="14"
                        height="110"
                        fill="#7a5a3a"
                    />
                    <circle cx="0" cy="-150" r="62" fill="#3f8a4f" />
                    <circle cx="-42" cy="-120" r="44" fill="#4f9e5c" />
                    <circle cx="44" cy="-118" r="46" fill="#367d47" />
                    <circle cx="10" cy="-190" r="40" fill="#5aae66" />
                </g>
            ))}

            {/* Daun di sudut atas */}
            <g className="gate-sway" fill="#4f9e5c">
                <ellipse
                    cx="60"
                    cy="40"
                    rx="70"
                    ry="22"
                    transform="rotate(25 60 40)"
                />
                <ellipse
                    cx="150"
                    cy="20"
                    rx="60"
                    ry="18"
                    transform="rotate(-10 150 20)"
                    fill="#3f8a4f"
                />
                <ellipse
                    cx="30"
                    cy="120"
                    rx="55"
                    ry="16"
                    transform="rotate(60 30 120)"
                    fill="#5aae66"
                />
            </g>
            <g className="gate-sway gate-sway-alt" fill="#4f9e5c">
                <ellipse
                    cx="1540"
                    cy="40"
                    rx="70"
                    ry="22"
                    transform="rotate(-25 1540 40)"
                />
                <ellipse
                    cx="1450"
                    cy="18"
                    rx="60"
                    ry="18"
                    transform="rotate(10 1450 18)"
                    fill="#3f8a4f"
                />
                <ellipse
                    cx="1575"
                    cy="130"
                    rx="55"
                    ry="16"
                    transform="rotate(-60 1575 130)"
                    fill="#5aae66"
                />
            </g>

            {/* Pita motif bintang di atas */}
            <rect width="1600" height="28" fill="url(#gs-star)" opacity="0.8" />
        </svg>
    );
}
