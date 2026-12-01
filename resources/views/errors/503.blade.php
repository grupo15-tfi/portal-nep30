{{--
    #156: página «Sitio en construcción». Laravel la muestra sola mientras el sitio está en mantenimiento:
        php artisan down        (para volver: php artisan up)
    No depende de Vite ni de la base de datos: estilos y dibujo van en el mismo archivo, así se ve aunque falle el resto.
    Con «reducir movimiento» activado, la escena queda quieta.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Sitio en construcción · N.E.P. y F.P. N.º 30</title>
<style>
    :root {
        --navy: #16225E; --primario: #23358C; --claro: #E3EDFA; --suave: #D3E2F7;
        --ambar: #E0A43A; --ambar-claro: #FFF1D6; --rojo: #C4473B; --verde: #2F8A55; --blanco: #FFFFFF;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; min-height: 100%; }
    body {
        min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center;
        padding: 2rem 1rem 3.5rem; background: var(--navy); color: var(--blanco);
        font-family: "Nunito", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; line-height: 1.5;
        overflow-x: hidden; position: relative;
    }
    /* Círculos de fondo, como la portada del sitio */
    body::before, body::after {
        content: ''; position: fixed; border-radius: 50%; border: 1px solid rgb(255 255 255 / .08); pointer-events: none;
    }
    body::before { width: 46rem; height: 46rem; top: -18rem; right: -16rem; }
    body::after { width: 28rem; height: 28rem; bottom: -14rem; left: -10rem; }

    main { width: 100%; max-width: 40rem; text-align: center; position: relative; z-index: 1; }
    .sello { display: inline-flex; align-items: center; gap: .6rem; margin-bottom: 1.5rem; color: var(--suave); font-weight: 700; font-size: .95rem; }
    .sello span.n { display: inline-flex; width: 2.6rem; height: 2.6rem; border-radius: 50%; align-items: center; justify-content: center;
        border: 2px solid var(--blanco); color: var(--blanco); font-family: Georgia, "Fraunces", serif; font-weight: 700; }

    .escena { width: 100%; max-width: 30rem; height: auto; display: block; margin: 0 auto 1.5rem; }

    h1 { font-family: "Fraunces", Georgia, serif; font-size: clamp(1.9rem, 6vw, 2.8rem); line-height: 1.1; margin: 0 0 .75rem; letter-spacing: -.02em; }
    p.texto { margin: 0 auto 1.5rem; max-width: 32rem; color: var(--suave); font-size: 1.05rem; }

    /* Barra de avance que se llena y vuelve a empezar */
    .avance { width: 100%; max-width: 22rem; height: .75rem; margin: 0 auto .5rem; border-radius: 999px; background: rgb(255 255 255 / .12); overflow: hidden; }
    .avance span { display: block; height: 100%; width: 35%; border-radius: inherit;
        background: repeating-linear-gradient(-45deg, var(--ambar) 0 10px, #F0C36B 10px 20px); animation: avanzar 3.2s ease-in-out infinite; }
    .avance-texto { font-size: .85rem; color: var(--suave); margin: 0 0 2rem; }

    .acciones { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; margin-bottom: 2.5rem; }
    .boton { display: inline-flex; align-items: center; gap: .5rem; min-height: 2.75rem; padding: 0 1.25rem; border-radius: 10px;
        font-weight: 700; text-decoration: none; background: var(--blanco); color: var(--primario); }
    .boton:hover { background: var(--claro); }
    .boton:focus-visible { outline: 3px solid var(--ambar); outline-offset: 3px; }

    /* Cinta de obra al pie */
    .cinta { position: fixed; left: 0; right: 0; bottom: 0; height: 1.75rem; z-index: 2;
        background: repeating-linear-gradient(-45deg, var(--ambar) 0 22px, var(--navy) 22px 44px);
        background-size: 62.2px 100%; animation: cinta 1.6s linear infinite; border-top: 3px solid var(--navy); }

    /* ---------- Animaciones de la escena ---------- */
    .gancho { animation: grua 6s ease-in-out infinite; }
    .cable { animation: cable 6s ease-in-out infinite; transform-origin: top; transform-box: fill-box; }
    .bloque-colgado { animation: bajar 6s ease-in-out infinite; }
    .ladrillo { opacity: 0; animation: apilar 6s ease-out infinite; }
    .engranaje { transform-box: fill-box; transform-origin: center; animation: girar 4s linear infinite; }
    .engranaje.inverso { animation-direction: reverse; animation-duration: 3s; }
    .nube { animation: nube 14s linear infinite; }
    .nube.lenta { animation-duration: 22s; animation-delay: -8s; }
    .baliza { animation: baliza 1s steps(2, end) infinite; }

    @keyframes grua { 0%, 10% { transform: translateX(0); } 40%, 60% { transform: translateX(-96px); } 90%, 100% { transform: translateX(0); } }
    @keyframes cable { 0%, 40% { transform: scaleY(1); } 50% { transform: scaleY(1.9); } 60%, 100% { transform: scaleY(1); } }
    @keyframes bajar { 0%, 40% { transform: translateY(0); opacity: 1; } 50% { transform: translateY(36px); opacity: 1; } 51%, 88% { opacity: 0; transform: translateY(0); } 100% { opacity: 1; } }
    @keyframes apilar { 0% { opacity: 0; transform: translateY(-14px); } 8% { opacity: 1; transform: translateY(0); } 92% { opacity: 1; } 100% { opacity: 0; } }
    @keyframes girar { to { transform: rotate(360deg); } }
    @keyframes nube { from { transform: translateX(-120px); } to { transform: translateX(520px); } }
    @keyframes baliza { 0% { opacity: 1; } 100% { opacity: .25; } }
    @keyframes avanzar { 0% { width: 8%; } 70% { width: 92%; } 100% { width: 92%; opacity: 0; } }
    @keyframes cinta { to { background-position: 62.2px 0; } }

    /* Quien pidió menos movimiento ve la escena quieta */
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after { animation: none !important; }
        .ladrillo { opacity: 1; }
        .avance span { width: 70%; }
    }
    @media (max-width: 30rem) {
        .acciones .boton { width: 100%; justify-content: center; }
    }
</style>
</head>
<body>
<main>
    <p class="sello"><span class="n" aria-hidden="true">30</span> N.E.P. y F.P. N.º 30 «Hna. María Delgado Valero»</p>

    <svg class="escena" viewBox="0 0 400 260" role="img" aria-labelledby="escena-titulo">
        <title id="escena-titulo">Una grúa apila ladrillos y arma el edificio de la escuela</title>

        <!-- Nubes -->
        <g fill="#FFFFFF" opacity=".12">
            <g class="nube"><ellipse cx="0" cy="40" rx="34" ry="12"/><ellipse cx="18" cy="32" rx="20" ry="12"/></g>
            <g class="nube lenta"><ellipse cx="0" cy="78" rx="26" ry="9"/><ellipse cx="14" cy="72" rx="15" ry="9"/></g>
        </g>

        <!-- Suelo -->
        <rect x="0" y="232" width="400" height="28" fill="#23358C"/>
        <rect x="0" y="230" width="400" height="4" fill="#E0A43A"/>

        <!-- Edificio: los ladrillos aparecen de a uno, de abajo hacia arriba -->
        <g>
            <rect x="60" y="120" width="150" height="110" rx="4" fill="#FFFFFF" opacity=".06"/>
            <g fill="#E3EDFA" stroke="#16225E" stroke-width="2">
                <!-- fila 1 -->
                <rect class="ladrillo" style="animation-delay:0s"   x="62"  y="206" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:.25s" x="111" y="206" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:.5s"  x="160" y="206" width="48" height="22" rx="3"/>
                <!-- fila 2 -->
                <rect class="ladrillo" style="animation-delay:.75s" x="62"  y="183" width="24" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:1s"   x="87"  y="183" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:1.25s" x="136" y="183" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:1.5s" x="185" y="183" width="23" height="22" rx="3"/>
                <!-- fila 3 -->
                <rect class="ladrillo" style="animation-delay:1.75s" x="62"  y="160" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:2s"   x="111" y="160" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:2.25s" x="160" y="160" width="48" height="22" rx="3"/>
                <!-- fila 4 (con el bloque que trae la grúa) -->
                <rect class="ladrillo" style="animation-delay:2.5s" x="62"  y="137" width="24" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:2.75s" x="87" y="137" width="48" height="22" rx="3"/>
                <rect class="ladrillo" style="animation-delay:3s"   x="136" y="137" width="48" height="22" rx="3" fill="#E0A43A"/>
            </g>
            <!-- Puerta y ventana -->
            <rect class="ladrillo" style="animation-delay:3.2s" x="121" y="190" width="28" height="40" rx="3" fill="#23358C"/>
            <circle class="ladrillo" style="animation-delay:3.2s" cx="144" cy="211" r="2.5" fill="#E0A43A"/>
        </g>

        <!-- Grúa -->
        <g>
            <rect x="300" y="40" width="14" height="190" fill="#E0A43A"/>
            <g stroke="#16225E" stroke-width="2" opacity=".6">
                <path d="M300 60 L314 80 M314 80 L300 100 M300 100 L314 120 M314 120 L300 140 M300 140 L314 160 M314 160 L300 180 M300 180 L314 200 M314 200 L300 220"/>
            </g>
            <rect x="120" y="34" width="230" height="10" fill="#E0A43A"/>
            <rect x="330" y="44" width="26" height="22" rx="3" fill="#C4473B"/>
            <path d="M307 34 L307 14 L180 34 M307 14 L345 34" fill="none" stroke="#E0A43A" stroke-width="3"/>
            <circle class="baliza" cx="307" cy="12" r="4" fill="#C4473B"/>
            <rect x="290" y="226" width="34" height="8" fill="#16225E"/>

            <!-- Carro, cable y bloque que se mueven -->
            <g class="gancho">
                <rect x="246" y="44" width="20" height="8" rx="2" fill="#16225E"/>
                <rect class="cable" x="255" y="52" width="2" height="42" fill="#FFFFFF" opacity=".8"/>
                <g class="bloque-colgado">
                    <path d="M250 94 L262 94 L256 102 Z" fill="#FFFFFF" opacity=".8"/>
                    <rect x="232" y="102" width="48" height="22" rx="3" fill="#E0A43A" stroke="#16225E" stroke-width="2"/>
                </g>
            </g>
        </g>

        <!-- Engranajes -->
        <g transform="translate(36 214)">
            <g class="engranaje">
                <path fill="#D3E2F7" d="M-4 -18h8l1 5 5 2 4-3 6 6-3 4 2 5 5 1v8l-5 1-2 5 3 4-6 6-4-3-5 2-1 5h-8l-1-5-5-2-4 3-6-6 3-4-2-5-5-1v-8l5-1 2-5-3-4 6-6 4 3 5-2z"/>
                <circle r="6" fill="#16225E"/>
            </g>
        </g>
        <g transform="translate(360 220)">
            <g class="engranaje inverso">
                <path fill="#E0A43A" d="M-3 -13h6l1 4 4 1 3-2 4 4-2 3 1 4 4 1v6l-4 1-1 4 2 3-4 4-3-2-4 1-1 4h-6l-1-4-4-1-3 2-4-4 2-3-1-4-4-1v-6l4-1 1-4-2-3 4-4 3 2 4-1z"/>
                <circle r="4" fill="#16225E"/>
            </g>
        </g>
    </svg>

    <h1>Estamos construyendo algo nuevo</h1>
    <p class="texto">
        El sitio del N.E.P. y F.P. N.º 30 está en obra: preparamos la oferta educativa, las sedes y el campus virtual.
        Volvé en un rato. ¡Falta poco!
    </p>

    <div class="avance" role="presentation"><span></span></div>
    <p class="avance-texto">Trabajando en las mejoras…</p>

    <p class="acciones">
        <a class="boton" href="javascript:location.reload()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5"/></svg>
            Volver a intentar
        </a>
    </p>
</main>
<div class="cinta" aria-hidden="true"></div>
</body>
</html>
