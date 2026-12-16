<?php
/**
 * XML de avisos para Zonaprop (Open / Grupo QuintoAndar).
 * Documentación: https://open-classifieds.notion.site/arg (sección XML).
 *
 * ESTADO: APAGADO. Mientras ZONAPROP_ACTIVO sea false, la dirección responde 404.
 *
 * OJO antes de activarlo: Zonaprop da de BAJA todo aviso que no venga en este
 * XML. Primero hay que acordar con ellos qué pasa con los avisos ya cargados a
 * mano y con el cupo del plan contratado.
 *
 * Vista previa (no publica nada, solo escribe un archivo local):
 *   php api/zonaprop.php <propiedades.json> <salida.xml>
 */

const ZONAPROP_ACTIVO = false;
const ZONAPROP_SITIO = 'https://marceloragonesepropiedades.com';
// Código con el que se asocia la inmobiliaria. A CONFIRMAR con Zonaprop.
const ZONAPROP_CODIGO_INMOBILIARIA = 'marcelo-ragonese-propiedades';
const ZONAPROP_PUBLICACION = 'SIMPLE'; // HOME / DESTACADO / SIMPLE / GRATIS: consume cupo del plan

// Tipo del panel => tipo de Zonaprop. A CONFIRMAR contra /v1/tipopropiedades
// (Departamento, Casa y PH figuran en la documentación; el resto no).
const ZONAPROP_TIPOS = [
    'Departamento' => 'Departamento',
    'Casa' => 'Casa',
    'Chalet' => 'Casa',
    'PH' => 'PH',
    'Dúplex' => 'PH',
    'Tríplex' => 'PH',
    'Terreno' => 'Terreno',
    'Lote' => 'Terreno',
    'Local' => 'Local comercial',
    'Salón' => 'Local comercial',
    'Oficina' => 'Oficina comercial',
    'Depósito' => 'Depósito',
    'Cochera' => 'Cochera',
];

// Zona (normalizada, sin Norte/Sur/Centro) => ubicación "Barrio,Partido,Zona,País".
// A CONFIRMAR contra /v1/ubicaciones. Una zona que no esté acá no se envía.
const ZONAPROP_ZONAS = [
    'ramos mejia' => 'Ramos Mejía,La Matanza,GBA Oeste,Argentina',
    'lomas del mirador' => 'Lomas del Mirador,La Matanza,GBA Oeste,Argentina',
    'san justo' => 'San Justo,La Matanza,GBA Oeste,Argentina',
    'villa luzuriaga' => 'Villa Luzuriaga,La Matanza,GBA Oeste,Argentina',
    'la tablada' => 'La Tablada,La Matanza,GBA Oeste,Argentina',
    'tapiales' => 'Tapiales,La Matanza,GBA Oeste,Argentina',
    'isidro casanova' => 'Isidro Casanova,La Matanza,GBA Oeste,Argentina',
    'gregorio de laferrere' => 'Gregorio de Laferrere,La Matanza,GBA Oeste,Argentina',
    'ciudadela' => 'Ciudadela,Tres de Febrero,GBA Oeste,Argentina',
    'caseros' => 'Caseros,Tres de Febrero,GBA Oeste,Argentina',
    'haedo' => 'Haedo,Morón,GBA Oeste,Argentina',
    'moron' => 'Morón,Morón,GBA Oeste,Argentina',
    'villa sarmiento' => 'Villa Sarmiento,Morón,GBA Oeste,Argentina',
    'el palomar' => 'El Palomar,Morón,GBA Oeste,Argentina',
    'castelar' => 'Castelar,Morón,GBA Oeste,Argentina',
    'ituzaingo' => 'Ituzaingó,Ituzaingó,GBA Oeste,Argentina',
    'francisco alvarez' => 'Francisco Álvarez,Moreno,GBA Oeste,Argentina',
    'la fraternidad - gral rodriguez' => 'General Rodríguez,General Rodríguez,GBA Oeste,Argentina',
    'villa del dique' => 'Villa del Dique,Calamuchita,Córdoba,Argentina',
    'miradores de la bahia | bahia grande | nordelta' => 'Nordelta,Tigre,GBA Norte,Argentina',
];

function zp_normalizar(string $s): string
{
    $s = strtr(mb_strtolower($s, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return trim((string)preg_replace('/\s+/', ' ', $s), " \t\n\r-.,");
}

function zp_ubicacion(string $zona): ?string
{
    $z = zp_normalizar($zona);
    if (isset(ZONAPROP_ZONAS[$z])) return ZONAPROP_ZONAS[$z];
    // "Ramos Mejía Sur", "San Justo (Centro)"
    $z = trim((string)preg_replace('/\s*\(?\b(norte|sur|este|oeste|centro)\b\)?$/', '', $z));
    return ZONAPROP_ZONAS[$z] ?? null;
}

/** "U$S 125.000" => [125000, 'USD'] ; "$500.000" => [500000, 'ARS'] ; null si no hay un número. */
function zp_precio(string $txt): ?array
{
    $moneda = preg_match('/u\s*\$\s*s|usd|us\$|d[oó]lar/iu', $txt) ? 'USD' : 'ARS';
    if (!preg_match('/\d[\d.]*/', $txt, $m)) return null;
    $monto = (int)str_replace('.', '', $m[0]);
    return $monto > 0 ? [$monto, $moneda] : null;
}

function zp_texto(string $s): string
{
    $s = function_exists('mb_scrub') ? mb_scrub($s, 'UTF-8') : $s;
    return trim((string)preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s));
}

function zp_youtube(string $url): ?string
{
    return preg_match('~(?:youtu\.be/|[?&]v=|/shorts/|/embed/)([A-Za-z0-9_-]{11})~', $url, $m) ? $m[1] : null;
}

/**
 * Datos que todavía no tienen código de Zonaprop confirmado: se escriben al
 * final de la descripción para que no se pierdan.
 */
function zp_descripcion(array $p, string $titulo): string
{
    $pr = $p['caracteristicas']['Principales'] ?? [];
    $datos = [];
    if (($n = (int)($p['amb'] ?? 0)) > 0) $datos[] = $n . ($n === 1 ? ' ambiente' : ' ambientes');
    if (($n = (int)($p['banos'] ?? 0)) > 0) $datos[] = $n . ($n === 1 ? ' baño' : ' baños');
    foreach (['Superficie cubierta', 'Cocheras', 'Bauleras', 'Metros de frente', 'Metros de fondo', 'Orientación', 'Acceso'] as $k) {
        if (!empty($pr[$k])) $datos[] = $k . ': ' . $pr[$k];
    }
    $si = [];
    foreach ((array)($p['caracteristicas'] ?? []) as $grupo => $items) {
        if ($grupo === 'Operación') continue;
        foreach ((array)$items as $k => $v) {
            if ($v === 'Sí' && !in_array($k, ['Apto crédito', 'Apto profesional', 'Gas natural'], true)) $si[zp_normalizar((string)$k)] = (string)$k;
        }
    }
    $partes = [zp_texto((string)($p['descripcion'] ?? '')) ?: $titulo];
    if ($datos) $partes[] = 'Datos: ' . implode(' · ', $datos) . '.';
    if ($si) $partes[] = 'Características: ' . implode(', ', $si) . '.';
    return zp_texto(implode("\n\n", $partes));
}

/** Solo códigos que figuran en el XML de ejemplo oficial de Argentina. */
function zp_caracteristicas(array $p, array &$avisos): array
{
    $pr = $p['caracteristicas']['Principales'] ?? [];
    $num = fn($k) => (int)preg_replace('/\D/', '', explode(',', (string)($pr[$k] ?? ''))[0]);
    $c = [];
    if ((int)($p['m2'] ?? 0) > 0) {
        $c[] = ['MEDIDAS|UNIDAD_DE_MEDIDA', 'CON1', null, 'M2'];
        $c[] = ['MEDIDAS|SUPERFICIE_TOTAL', 'CFT100', (int)$p['m2'], null];
    } else {
        $avisos[] = 'sin superficie';
    }
    if ((int)($p['dorm'] ?? 0) > 0) $c[] = ['PRINCIPALES|DORMITORIO', 'CFT2', (int)$p['dorm'], null];
    if ($num('Antigüedad') > 0) $c[] = ['PRINCIPALES|ANTIGUEDAD', 'CFT5', $num('Antigüedad'), null];
    if (($e = $num('Expensas')) >= 1000) $c[] = ['PRINCIPALES|EXPENSAS', 'CFT6', $e, null];
    elseif ($e > 0) $avisos[] = "expensas de \$ $e parecen mal cargadas (no se envían)";
    if (($pr['Apto crédito'] ?? '') === 'Sí') $c[] = ['GENERALES|APTO_CREDITO', '1000001', null, '1'];
    if (($pr['Apto profesional'] ?? '') === 'Sí') $c[] = ['GENERALES|APTO_PROFESIONAL', '1000004', null, '1'];
    if (($p['caracteristicas']['Servicios']['Gas natural'] ?? '') === 'Sí') $c[] = ['SERVICIOS|GAS_NATURAL', '1000125', null, '1'];
    if (($pr['Disposición'] ?? '') === 'Frente') $c[] = ['GENERALES|DISPOSICION', '1000019', null, '1000029'];
    return $c;
}

/**
 * Arma el XML. Nunca lee ni incluye "interno" (agente y datos del propietario).
 * @return array{xml:string, enviados:int, excluidos:array, avisos:array}
 */
function zonaprop_generar(array $propiedades): array
{
    $x = new XMLWriter();
    $x->openMemory();
    $x->setIndent(true);
    $x->startDocument('1.0', 'UTF-8');
    $tag = function (string $n, $v) use ($x) { $x->writeElement($n, zp_texto((string)$v)); };
    $x->startElement('OpenNavent');
    $tag('fechaDeModificacion', (string)(int)floor(microtime(true) * 1000));
    $x->startElement('Avisos');

    $enviados = 0; $excluidos = []; $avisos = []; $vistos = [];
    foreach ($propiedades as $p) {
        if (!is_array($p) || ($p['activa'] ?? true) === false) continue;
        $id = (string)($p['id'] ?? '');
        $tipo = ZONAPROP_TIPOS[$p['tipo'] ?? ''] ?? null;
        $ubic = zp_ubicacion((string)($p['zona'] ?? ''));
        $precio = zp_precio((string)($p['precio'] ?? ''));
        $dir = zp_texto((string)($p['direccion'] ?? ''));
        $fotos = array_values(array_filter((array)($p['fotos'] ?? []), fn($f) => is_string($f) && preg_match('~^assets/propiedades/[A-Za-z0-9._-]+\.(webp|jpe?g|png)$~i', $f)));

        $faltas = [];
        if ($id === '' || isset($vistos[$id])) $faltas[] = 'código vacío o repetido';
        if (!$tipo) $faltas[] = 'tipo sin equivalente: ' . ($p['tipo'] ?? '');
        if (!in_array($p['operacion'] ?? '', ['Venta', 'Alquiler'], true)) $faltas[] = 'operación no reconocida';
        if (!$ubic) $faltas[] = 'zona no reconocida: ' . ($p['zona'] ?? '');
        if (!$precio) $faltas[] = 'sin precio numérico';
        if ($dir === '') $faltas[] = 'sin dirección';
        if (!$fotos) $faltas[] = 'sin fotos';
        if ($faltas) { $excluidos[$id] = $faltas; continue; }
        $vistos[$id] = true;

        $notas = [];
        $titulo = zp_texto((string)($p['titulo'] ?? ''));
        if (mb_strlen($titulo) < 10) $titulo = $p['tipo'] . ' en ' . $p['operacion'] . ' en ' . explode(',', $ubic)[0];
        if (mb_strlen($titulo) > 100) $titulo = rtrim(mb_substr($titulo, 0, 99)) . '…';
        if (zp_texto((string)($p['descripcion'] ?? '')) === '') $notas[] = 'sin descripción (va una automática)';

        $x->startElement('Aviso');
        $tag('codigoAviso', $id);
        $tag('claveReferencia', $id);
        $tag('titulo', $titulo);
        $tag('descripcion', zp_descripcion($p, $titulo));
        $x->startElement('tipoDePropiedad'); $tag('tipo', $tipo); $x->endElement();

        $x->startElement('caracteristicas');
        foreach (zp_caracteristicas($p, $notas) as [$nombre, $cod, $valor, $idValor]) {
            $x->startElement('caracteristica');
            $tag('nombre', $nombre); $tag('id', $cod);
            if ($valor !== null) $tag('valor', $valor);
            if ($idValor !== null) $tag('idValor', $idValor);
            $x->endElement();
        }
        $x->endElement();

        $x->startElement('precios'); $x->startElement('precio');
        $tag('operacion', mb_strtoupper($p['operacion'])); $tag('monto', $precio[0]); $tag('moneda', $precio[1]);
        $x->endElement(); $x->endElement();

        $x->startElement('multimedia'); $x->startElement('imagenes');
        foreach (array_slice($fotos, 0, 50) as $f) {
            $x->startElement('imagen'); $tag('urlImagen', ZONAPROP_SITIO . '/' . $f); $x->endElement();
        }
        $x->endElement();
        $videos = array_filter(array_map(fn($v) => is_string($v) ? zp_youtube($v) : null, (array)($p['videos'] ?? [])));
        if ($videos) {
            $x->startElement('videos');
            foreach ($videos as $v) { $x->startElement('video'); $tag('codigoVideo', $v); $x->endElement(); }
            $x->endElement();
        }
        $x->endElement();

        $lat = (float)($p['lat'] ?? 0); $lng = (float)($p['lng'] ?? 0);
        $coord = $lat > -35.3 && $lat < -34.1 && $lng > -59.3 && $lng < -58.1; // GBA y CABA
        if (!$coord) $notas[] = $lat || $lng ? 'coordenadas fuera de zona (no se envían)' : 'sin coordenadas (mapa aproximado)';
        $x->startElement('localizacion');
        $tag('ubicacion', $ubic); $tag('direccion', $dir);
        if ($coord) { $tag('latitud', $lat); $tag('longitud', $lng); }
        $tag('muestraMapa', $coord ? 'EXACTO' : 'APROXIMADO');
        $x->endElement();

        $x->startElement('publicacion'); $tag('tipoDePublicacion', ZONAPROP_PUBLICACION); $x->endElement();
        // Sin mail ni teléfono: Zonaprop usa los de la cuenta de la inmobiliaria.
        $x->startElement('publicador'); $tag('codigoInmobiliaria', ZONAPROP_CODIGO_INMOBILIARIA); $x->endElement();
        $x->endElement();

        $enviados++;
        if ($notas) $avisos[$id] = $notas;
    }
    $x->endElement(); $x->endElement(); $x->endDocument();
    return ['xml' => $x->outputMemory(), 'enviados' => $enviados, 'excluidos' => $excluidos, 'avisos' => $avisos];
}

if (PHP_SAPI === 'cli') {
    if (realpath($argv[0] ?? '') !== __FILE__) return;
    $props = json_decode((string)@file_get_contents($argv[1] ?? ''), true);
    if (!is_array($props) || empty($argv[2])) { fwrite(STDERR, "Uso: php api/zonaprop.php <propiedades.json> <salida.xml>\n"); exit(1); }
    $r = zonaprop_generar($props);
    file_put_contents($argv[2], $r['xml']);
    echo $r['enviados'], " avisos en el XML\n";
    foreach (['excluidos' => 'QUEDA AFUERA', 'avisos' => 'a revisar'] as $k => $rotulo) {
        foreach ($r[$k] as $id => $m) echo "$rotulo $id: ", implode('; ', $m), "\n";
    }
    exit;
}

if (!ZONAPROP_ACTIVO) { http_response_code(404); exit; }

define('PROPS_ENTRY', true);
require_once __DIR__ . '/propiedades_store.php';
$r = zonaprop_generar(propiedades_cargar());
// Nunca entregar una lista vacía: Zonaprop daría de baja todos los avisos.
if ($r['enviados'] === 0) { http_response_code(503); header('Retry-After: 3600'); exit; }
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
echo $r['xml'];
