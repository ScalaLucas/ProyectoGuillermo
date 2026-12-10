"""Franja del calendario: logo dorado vectorizado a la izquierda y QR de la web a la derecha.
Genera PDF vectorial, SVG y una vista previa PNG sobre fondo negro."""
import sys, numpy as np, potrace, qrcode
from PIL import Image, ImageDraw
from reportlab.pdfgen import canvas
from reportlab.lib.units import mm
from reportlab.lib.colors import Color

LOGO = sys.argv[1]
OUT = sys.argv[2]  # carpeta de salida
URL = "https://marceloragonesepropiedades.com"
TEXTO_URL = "marceloragonesepropiedades.com"

# --- Logo: escalar x4 y vectorizar el canal alfa ---
img = Image.open(LOGO).convert("RGBA")
alpha_full = np.array(img)[:, :, 3]
opacos = np.array(img)[alpha_full > 200][:, :3]
oro = tuple(int(v) for v in np.median(opacos, axis=0))
ESC = 4
big = img.resize((img.width * ESC, img.height * ESC), Image.LANCZOS)
mask = np.array(big)[:, :, 3] > 128
ys, xs = np.where(mask)
x0, x1, y0, y1 = xs.min(), xs.max() + 1, ys.min(), ys.max() + 1
mask = mask[y0:y1, x0:x1]
LW, LH = mask.shape[1], mask.shape[0]
plist = potrace.Bitmap(~mask).trace(turdsize=8, alphamax=1.0, opticurve=True, opttolerance=0.2)

# --- Medidas de la franja (mm) ---
W, H = 210.0, 50.0
logo_h = 36.0
logo_w = logo_h * LW / LH
logo_x, logo_y = 22.0, (H - logo_h) / 2          # corrido a la izquierda
qr_size = 30.0
txt_size = 2.6                                      # alto de letra del link (pt aprox = mm*2.83)
qr_x = W - 22.0 - qr_size
qr_y = (H - qr_size - 4.5) / 2 + 4.5                # deja lugar abajo para el link
k = logo_h / LH                                     # px -> mm

qr = qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M, border=0)
qr.add_data(URL); qr.make(fit=True)
mods = qr.get_matrix(); N = len(mods); m = qr_size / N
runs = []  # (fila, columna inicial, largo) de módulos seguidos
for r in range(N):
    cc = 0
    while cc < N:
        if mods[r][cc]:
            st = cc
            while cc < N and mods[r][cc]: cc += 1
            runs.append((r, st, cc - st))
        else:
            cc += 1

hexoro = "#%02X%02X%02X" % oro

def segs_svg(curve, fx, fy):
    s = "M%.3f %.3f" % (fx(curve.start_point.x), fy(curve.start_point.y))
    for sg in curve.segments:
        if sg.is_corner:
            s += "L%.3f %.3fL%.3f %.3f" % (fx(sg.c.x), fy(sg.c.y), fx(sg.end_point.x), fy(sg.end_point.y))
        else:
            s += "C%.3f %.3f %.3f %.3f %.3f %.3f" % (fx(sg.c1.x), fy(sg.c1.y), fx(sg.c2.x), fy(sg.c2.y), fx(sg.end_point.x), fy(sg.end_point.y))
    return s + "Z"

# ---------- SVG (y hacia abajo, unidades mm) ----------
fx = lambda x: logo_x + x * k
fy = lambda y: logo_y + y * k
d = "".join(segs_svg(c, fx, fy) for c in plist)
qr_rects = "".join('<rect x="%.3f" y="%.3f" width="%.3f" height="%.3f"/>' % (qr_x + st * m, (H - qr_y - qr_size) + r * m, n * m, m + 0.02)
                   for r, st, n in runs)
svg = f'''<svg xmlns="http://www.w3.org/2000/svg" width="{W}mm" height="{H}mm" viewBox="0 0 {W} {H}">
  <title>Franja calendario - Marcelo Ragonese Propiedades</title>
  <g id="logo" fill="{hexoro}" fill-rule="evenodd"><path d="{d}"/></g>
  <g id="qr" fill="{hexoro}">{qr_rects}</g>
  <text id="link" x="{qr_x + qr_size/2:.3f}" y="{H - qr_y + 4.2:.3f}" font-family="Times New Roman, serif" font-size="{txt_size}" text-anchor="middle" letter-spacing="0.15" fill="{hexoro}">{TEXTO_URL}</text>
</svg>'''
open(f"{OUT}/franja-calendario.svg", "w").write(svg)

# ---------- PDF vectorial (reportlab: y hacia arriba) ----------
c = canvas.Canvas(f"{OUT}/franja-calendario.pdf", pagesize=(W * mm, H * mm))
c.setTitle("Franja calendario - Marcelo Ragonese Propiedades")
col = Color(oro[0] / 255, oro[1] / 255, oro[2] / 255)
c.setFillColor(col)
px = lambda x: (logo_x + x * k) * mm
py = lambda y: (H - logo_y - y * k) * mm
p = c.beginPath()
for cv in plist:
    p.moveTo(px(cv.start_point.x), py(cv.start_point.y))
    for sg in cv.segments:
        if sg.is_corner:
            p.lineTo(px(sg.c.x), py(sg.c.y)); p.lineTo(px(sg.end_point.x), py(sg.end_point.y))
        else:
            p.curveTo(px(sg.c1.x), py(sg.c1.y), px(sg.c2.x), py(sg.c2.y), px(sg.end_point.x), py(sg.end_point.y))
    p.close()
c.drawPath(p, stroke=0, fill=1, fillMode=0)  # 0 = even-odd
for r, st, n in runs:
    c.rect((qr_x + st * m) * mm, (qr_y + qr_size - (r + 1) * m - 0.02) * mm, n * m * mm, (m + 0.02) * mm, stroke=0, fill=1)
c.setFont("Times-Roman", txt_size * 2.835)
c.drawCentredString((qr_x + qr_size / 2) * mm, (qr_y - 4.2) * mm, TEXTO_URL)
c.showPage(); c.save()

# ---------- Vista previa sobre negro (solo para ver, no se imprime) ----------
S = 10  # px por mm
prev = Image.new("RGB", (int(W * S), int(H * S)), (18, 18, 18))
lm = Image.fromarray((mask * 255).astype("uint8")).resize((int(logo_w * S), int(logo_h * S)), Image.LANCZOS)
prev.paste(Image.new("RGB", lm.size, oro), (int(logo_x * S), int(logo_y * S)), lm)
dr = ImageDraw.Draw(prev)
for r in range(N):
    for cc in range(N):
        if mods[r][cc]:
            X = (qr_x + cc * m) * S; Y = (H - qr_y - qr_size + r * m) * S
            dr.rectangle([X, Y, X + m * S, Y + m * S], fill=oro)
prev.save(f"{OUT}/vista-previa.png")

# QR suelto en negro, por si la imprenta lo quiere en otro color
qrimg = qrcode.make(URL, box_size=40, border=4, error_correction=qrcode.constants.ERROR_CORRECT_M)
qrimg.save(f"{OUT}/qr-web-negro.png")
print("oro", hexoro, "logo mm", round(logo_w, 1), "x", logo_h, "curvas", len(plist), "qr", N)
