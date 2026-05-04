#!/usr/bin/env python3
"""
TasteKart — generate_receipt.py
Generates a beautiful, branded PDF receipt and writes raw bytes to stdout.
Called by download_file.php:
    python3 generate_receipt.py '<json_payload>'
"""

import sys
import json
import io
from reportlab.lib.pagesizes import A4
from reportlab.lib import colors
from reportlab.lib.units import mm
from reportlab.pdfgen import canvas
from reportlab.platypus import Table, TableStyle
from reportlab.lib.enums import TA_CENTER, TA_RIGHT, TA_LEFT

# ── Brand Colours ──────────────────────────────────────────────────────────────
FIRE        = colors.HexColor("#FF4D1C")   # primary orange-red
FIRE2       = colors.HexColor("#FF7240")   # lighter orange
DARK_BG     = colors.HexColor("#13131A")   # near-black background
DARK_CARD   = colors.HexColor("#1C1C24")   # card surface
BORDER_LINE = colors.HexColor("#2E2E3A")   # subtle border
GOLD        = colors.HexColor("#FFB800")   # accent gold
WHITE       = colors.white
OFF_WHITE   = colors.HexColor("#F0EFE9")
MUTED       = colors.HexColor("#8A8A9A")
GREEN_OK    = colors.HexColor("#22C55E")
AMBER       = colors.HexColor("#F59E0B")

PAGE_W, PAGE_H = A4          # 595.28 × 841.89 pt
MARGIN_X = 28 * mm
CONTENT_W = PAGE_W - 2 * MARGIN_X


def status_color(status: str):
    s = status.lower()
    if s in ("delivered", "completed"):
        return GREEN_OK
    if s in ("pending", "processing"):
        return AMBER
    return FIRE2


def draw_rounded_rect(c: canvas.Canvas, x, y, w, h, r, fill_color=None, stroke_color=None):
    p = c.beginPath()
    p.roundRect(x, y, w, h, r)
    if fill_color:
        c.setFillColor(fill_color)
    if stroke_color:
        c.setStrokeColor(stroke_color)
        c.setLineWidth(0.5)
    c.drawPath(p, fill=1 if fill_color else 0, stroke=1 if stroke_color else 0)


def build_pdf(data: dict) -> bytes:
    buf = io.BytesIO()
    c = canvas.Canvas(buf, pagesize=A4)
    c.setTitle(f"TasteKart Receipt — Order #{data['id']}")

    y = PAGE_H  # current y-cursor (top → bottom)

    # ── FULL-PAGE DARK BACKGROUND ───────────────────────────────────────────────
    c.setFillColor(DARK_BG)
    c.rect(0, 0, PAGE_W, PAGE_H, fill=1, stroke=0)

    # ── HEADER BAND ─────────────────────────────────────────────────────────────
    header_h = 72 * mm
    # gradient-ish: draw two overlapping rects
    c.setFillColor(colors.HexColor("#1A1A24"))
    c.rect(0, PAGE_H - header_h, PAGE_W, header_h, fill=1, stroke=0)

    # Fire accent stripe (top edge)
    c.setFillColor(FIRE)
    c.rect(0, PAGE_H - 3, PAGE_W, 3, fill=1, stroke=0)

    # Decorative circle (right side)
    c.setFillColor(colors.HexColor("#FF4D1C1A"))  # translucent but PDF won't do alpha on canvas easily, use a flat tone
    c.setFillColor(colors.HexColor("#201820"))
    c.circle(PAGE_W - 10 * mm, PAGE_H - 5 * mm, 48 * mm, fill=1, stroke=0)
    c.setFillColor(colors.HexColor("#1E1424"))
    c.circle(PAGE_W - 10 * mm, PAGE_H - 5 * mm, 34 * mm, fill=1, stroke=0)

    # Logo text  🍔  TasteKart
    c.setFillColor(WHITE)
    c.setFont("Helvetica-Bold", 26)
    c.drawString(MARGIN_X, PAGE_H - 22 * mm, "TasteKart")

    # Fire dot under logo
    c.setFillColor(FIRE)
    c.circle(MARGIN_X + 78 * mm, PAGE_H - 21 * mm, 2.5, fill=1, stroke=0)

    # Tagline
    c.setFillColor(MUTED)
    c.setFont("Helvetica", 9)
    c.drawString(MARGIN_X, PAGE_H - 28 * mm, "Delicious food, delivered fast.")

    # "RECEIPT" badge
    badge_x = MARGIN_X
    badge_y = PAGE_H - 44 * mm
    badge_w = 22 * mm
    badge_h = 6.5 * mm
    draw_rounded_rect(c, badge_x, badge_y, badge_w, badge_h, 3, fill_color=FIRE)
    c.setFillColor(WHITE)
    c.setFont("Helvetica-Bold", 8)
    c.drawCentredString(badge_x + badge_w / 2, badge_y + 2 * mm, "RECEIPT")

    # Order # large
    c.setFillColor(WHITE)
    c.setFont("Helvetica-Bold", 19)
    c.drawString(MARGIN_X, PAGE_H - 56 * mm, f"Order  #  {data['id']}")

    # Date right-aligned
    c.setFillColor(MUTED)
    c.setFont("Helvetica", 9)
    c.drawRightString(PAGE_W - MARGIN_X, PAGE_H - 44 * mm, data.get("date", ""))

    # Status pill
    status_txt = data.get("status", "pending").upper()
    sc = status_color(data.get("status", ""))
    spl_w = c.stringWidth(status_txt, "Helvetica-Bold", 8) + 10 * mm
    spl_x = PAGE_W - MARGIN_X - spl_w
    spl_y = PAGE_H - 52 * mm
    draw_rounded_rect(c, spl_x, spl_y, spl_w, 6 * mm, 3, fill_color=sc)
    c.setFillColor(WHITE)
    c.setFont("Helvetica-Bold", 8)
    c.drawCentredString(spl_x + spl_w / 2, spl_y + 1.8 * mm, status_txt)

    # Restaurant
    c.setFillColor(FIRE2)
    c.setFont("Helvetica-Bold", 10)
    c.drawString(MARGIN_X, PAGE_H - 64 * mm, data.get("restaurant", ""))

    # ── BODY ────────────────────────────────────────────────────────────────────
    y = PAGE_H - header_h - 6 * mm

    def section_title(label):
        nonlocal y
        y -= 7 * mm
        c.setFillColor(FIRE)
        c.rect(MARGIN_X, y + 1 * mm, 2.5, 5 * mm, fill=1, stroke=0)
        c.setFillColor(OFF_WHITE)
        c.setFont("Helvetica-Bold", 10)
        c.drawString(MARGIN_X + 5 * mm, y + 1.5 * mm, label)
        y -= 3 * mm
        # thin line
        c.setStrokeColor(BORDER_LINE)
        c.setLineWidth(0.4)
        c.line(MARGIN_X, y, PAGE_W - MARGIN_X, y)
        y -= 4 * mm

    def info_row(label, value, value_color=OFF_WHITE):
        nonlocal y
        c.setFillColor(MUTED)
        c.setFont("Helvetica", 9)
        c.drawString(MARGIN_X + 2 * mm, y, label)
        c.setFillColor(value_color)
        c.setFont("Helvetica-Bold", 9)
        c.drawRightString(PAGE_W - MARGIN_X - 2 * mm, y, value)
        y -= 6 * mm

    # ── ORDER INFO CARD ─────────────────────────────────────────────────────────
    section_title("ORDER DETAILS")
    info_row("Payment Method", data.get("payment_method", "N/A"))
    info_row("Estimated Delivery", str(data.get("est_delivery", "30-45 min")))
    info_row("Delivery Address", data.get("address", "N/A"))

    # ── ITEMS SECTION ───────────────────────────────────────────────────────────
    section_title("ITEMS ORDERED")

    items = data.get("items", [])

    # Table header
    col_w = [CONTENT_W * 0.50, CONTENT_W * 0.15, CONTENT_W * 0.17, CONTENT_W * 0.18]
    header_row = ["Item", "Qty", "Unit Price", "Total"]

    # Build rows
    table_data = [header_row]
    subtotal = 0.0
    for it in items:
        line_total = it["price"] * it["qty"]
        subtotal += line_total
        table_data.append([
            it["name"],
            str(it["qty"]),
            f"BDT {it['price']:,.2f}",
            f"BDT {line_total:,.2f}",
        ])

    tbl = Table(table_data, colWidths=col_w)
    tbl.setStyle(TableStyle([
        # Header
        ("BACKGROUND",  (0, 0), (-1, 0), colors.HexColor("#252533")),
        ("TEXTCOLOR",   (0, 0), (-1, 0), FIRE2),
        ("FONTNAME",    (0, 0), (-1, 0), "Helvetica-Bold"),
        ("FONTSIZE",    (0, 0), (-1, 0), 8.5),
        ("BOTTOMPADDING", (0, 0), (-1, 0), 5),
        ("TOPPADDING",    (0, 0), (-1, 0), 5),
        # Body rows
        ("FONTNAME",    (0, 1), (-1, -1), "Helvetica"),
        ("FONTSIZE",    (0, 1), (-1, -1), 8.5),
        ("TEXTCOLOR",   (0, 1), (-1, -1), OFF_WHITE),
        ("TEXTCOLOR",   (1, 1), (1, -1), MUTED),   # qty muted
        ("ROWBACKGROUNDS", (0, 1), (-1, -1),
            [colors.HexColor("#1C1C26"), colors.HexColor("#1A1A22")]),
        ("BOTTOMPADDING", (0, 1), (-1, -1), 5),
        ("TOPPADDING",    (0, 1), (-1, -1), 5),
        # Alignment
        ("ALIGN",  (1, 0), (1, -1), "CENTER"),
        ("ALIGN",  (2, 0), (3, -1), "RIGHT"),
        ("ALIGN",  (0, 0), (0, -1), "LEFT"),
        # Grid
        ("LINEBELOW",  (0, 0), (-1, 0), 0.5, FIRE),
        ("LINEBELOW",  (0, 1), (-1, -2), 0.3, BORDER_LINE),
        ("BOX",        (0, 0), (-1, -1), 0.5, BORDER_LINE),
        # Left padding
        ("LEFTPADDING",  (0, 0), (0, -1), 8),
        ("RIGHTPADDING", (-1, 0), (-1, -1), 8),
    ]))

    tbl_w, tbl_h = CONTENT_W, len(table_data) * 7.5 * mm
    tbl.wrapOn(c, CONTENT_W, PAGE_H)
    tbl_h = tbl._height  # actual height after wrap
    tbl.drawOn(c, MARGIN_X, y - tbl_h)
    y -= tbl_h + 6 * mm

    # ── TOTALS ──────────────────────────────────────────────────────────────────
    section_title("SUMMARY")

    total_amount = float(data.get("total", 0))
    delivery_fee = max(0.0, total_amount - subtotal)

    info_row("Subtotal", f"BDT {subtotal:,.2f}")
    info_row("Delivery Fee", f"BDT {delivery_fee:,.2f}", value_color=FIRE2 if delivery_fee > 0 else GREEN_OK)

    # TOTAL row — highlighted card
    y -= 2 * mm
    total_card_h = 11 * mm
    draw_rounded_rect(c, MARGIN_X, y - total_card_h + 3 * mm,
                      CONTENT_W, total_card_h, 5,
                      fill_color=colors.HexColor("#252533"),
                      stroke_color=FIRE)
    c.setFillColor(MUTED)
    c.setFont("Helvetica-Bold", 10)
    c.drawString(MARGIN_X + 4 * mm, y - 5 * mm, "TOTAL PAID")
    c.setFillColor(FIRE)
    c.setFont("Helvetica-Bold", 14)
    c.drawRightString(PAGE_W - MARGIN_X - 4 * mm, y - 5 * mm,
                      f"BDT {total_amount:,.2f}")
    y -= total_card_h + 6 * mm

    # ── DIVIDER ─────────────────────────────────────────────────────────────────
    c.setStrokeColor(BORDER_LINE)
    c.setDash(3, 4)
    c.setLineWidth(0.5)
    c.line(MARGIN_X, y, PAGE_W - MARGIN_X, y)
    c.setDash()
    y -= 8 * mm

    # ── FOOTER THANK-YOU ────────────────────────────────────────────────────────
    c.setFillColor(WHITE)
    c.setFont("Helvetica-Bold", 13)
    c.drawCentredString(PAGE_W / 2, y, "Thank you for your order!")
    y -= 6 * mm
    c.setFillColor(MUTED)
    c.setFont("Helvetica", 8.5)
    c.drawCentredString(PAGE_W / 2, y, "We hope you enjoy every bite.")
    y -= 10 * mm

    # ── FOOTER CONTACT ROW ──────────────────────────────────────────────────────
    contact_card_h = 13 * mm
    draw_rounded_rect(c, MARGIN_X, y - contact_card_h + 3 * mm,
                      CONTENT_W, contact_card_h, 5,
                      fill_color=colors.HexColor("#1C1C26"))

    c.setFillColor(FIRE2)
    c.setFont("Helvetica-Bold", 8.5)
    c.drawString(MARGIN_X + 5 * mm, y - 3.5 * mm, "+880 01792920637")
    c.setFillColor(MUTED)
    c.setFont("Helvetica", 8)
    c.drawString(MARGIN_X + 5 * mm, y - 8 * mm, "tastekart@gmail.com")

    c.setFillColor(MUTED)
    c.setFont("Helvetica", 8)
    c.drawRightString(PAGE_W - MARGIN_X - 5 * mm, y - 3.5 * mm, "www.tastekart.com")
    c.setFillColor(colors.HexColor("#555565"))
    c.setFont("Helvetica", 7.5)
    c.drawRightString(PAGE_W - MARGIN_X - 5 * mm, y - 8 * mm, "© 2025 TasteKart. All rights reserved.")

    y -= contact_card_h + 8 * mm

    # ── BOTTOM FIRE BAR ─────────────────────────────────────────────────────────
    c.setFillColor(FIRE)
    c.rect(0, 0, PAGE_W, 3, fill=1, stroke=0)

    # Tiny powered-by at very bottom
    c.setFillColor(colors.HexColor("#333344"))
    c.setFont("Helvetica", 6.5)
    c.drawCentredString(PAGE_W / 2, 6, "Generated by TasteKart Receipt System")

    c.save()
    return buf.getvalue()


def main():
    if len(sys.argv) < 2:
        sys.exit(1)

    try:
        data = json.loads(sys.argv[1])
    except json.JSONDecodeError:
        sys.exit(1)

    try:
        pdf_bytes = build_pdf(data)
        sys.stdout.buffer.write(pdf_bytes)
    except Exception as e:
        sys.stderr.write(f"generate_receipt.py error: {e}\n")
        sys.exit(1)


if __name__ == "__main__":
    main()
