"""Shared helpers for the data builds: trilingual text checks and review workbooks."""
import re
import unicodedata

SINHALA = re.compile(r"[඀-෿]")
TAMIL = re.compile(r"[஀-௿]")


def check_text(where, en, si, ta, errors, need_script=True):
    """Appends problems to errors. need_script: Sinhala / Tamil text must contain its own script."""
    for lang, s in (("en", en), ("si", si), ("ta", ta)):
        if not s or not s.strip():
            errors.append(f"{where}: empty {lang} text")
            continue
        if unicodedata.normalize("NFC", s) != s:
            errors.append(f"{where}: {lang} text is not NFC-normalised")
        if s != s.strip() or "  " in s:
            errors.append(f"{where}: {lang} text has extra spaces")
    if si and TAMIL.search(si):
        errors.append(f"{where}: Tamil letters in the Sinhala text")
    if ta and SINHALA.search(ta):
        errors.append(f"{where}: Sinhala letters in the Tamil text")
    if ta and re.search(r"[‌‍]", ta):
        errors.append(f"{where}: zero-width joiner in the Tamil text")
    if si:
        for m in re.finditer("‍", si):
            if m.start() == 0 or si[m.start() - 1] != "්":
                errors.append(f"{where}: zero-width joiner not after ් in the Sinhala text")
        # ්ය / ්ර without a joiner: either a missing yansaya / rakaransaya joiner, or a compound written with
        # hal-kirima (පස්යාල). After ර it is a repaya (කාර්ය), which is fine.
        if re.search("(?<!ර)්[යර]", si):
            errors.append(f"{where}: ්ය or ්ර without zero-width joiner in the Sinhala text (yansaya / rakaransaya, or intended?)")
    if need_script:
        if si and not SINHALA.search(si):
            errors.append(f"{where}: Sinhala text has no Sinhala letters")
        if ta and not TAMIL.search(ta):
            errors.append(f"{where}: Tamil text has no Tamil letters")


# ------------------------------------------------------------------ workbook
def make_workbook():
    from openpyxl import Workbook
    from openpyxl.styles import Alignment, Border, Font, PatternFill, Side

    class Book:
        TEAL = "0F766E"
        HEAD_FONT = Font(name="Arial", bold=True, color="FFFFFF", size=10)
        HEAD_FILL = PatternFill("solid", fgColor="0F766E")
        INPUT_FILL = PatternFill("solid", fgColor="FFF2CC")
        FLAG_FILL = PatternFill("solid", fgColor="FDE2E1")
        BODY = Font(name="Arial", size=10)
        BOLD = Font(name="Arial", size=10, bold=True)
        H1 = Font(name="Arial", size=14, bold=True, color="0F766E")
        H2 = Font(name="Arial", size=11, bold=True)
        WARN = Font(name="Arial", size=10, bold=True, color="9C5700")
        INDIC = Font(name="Nirmala UI", size=11)
        WRAP = Alignment(wrap_text=True, vertical="top")
        THIN = Border(bottom=Side(style="thin", color="DDDDDD"))

        def __init__(self):
            self.wb = Workbook()
            self.first = True

        def text_sheet(self, title, lines, width=110):
            """lines: list of (text, style) where style is h1, h2, warn, body."""
            ws = self.wb.active if self.first else self.wb.create_sheet(title)
            self.first = False
            ws.title = title
            ws.column_dimensions["A"].width = width
            for i, (t, style) in enumerate(lines, 1):
                c = ws.cell(row=i, column=1, value=t)
                c.font = {"h1": self.H1, "h2": self.H2, "warn": self.WARN, "body": self.BODY, "si": self.INDIC, "ta": self.INDIC}[style]
                c.alignment = self.WRAP
            return ws

        def sheet(self, title, columns, data, freeze="B2", lists=None):
            """columns: (header, key or callable or None, width, kind); kind: text, si, ta, input, flags.
            lists: header -> Excel list formula for a dropdown. Columns whose header ends in 'review' get OK/Change/Unsure."""
            from openpyxl.styles import Alignment
            from openpyxl.utils import get_column_letter
            from openpyxl.worksheet.datavalidation import DataValidation
            ws = self.wb.active if self.first else self.wb.create_sheet(title)
            self.first = False
            ws.title = title
            for ci, (head, _, width, kind) in enumerate(columns, 1):
                cell = ws.cell(row=1, column=ci, value=head)
                cell.font, cell.fill = self.HEAD_FONT, self.HEAD_FILL
                cell.alignment = Alignment(wrap_text=True, vertical="center")
                ws.column_dimensions[get_column_letter(ci)].width = width
            for ri, item in enumerate(data, 2):
                for ci, (_, getter, _, kind) in enumerate(columns, 1):
                    v = getter(item) if callable(getter) else (item.get(getter, "") if getter else "")
                    cell = ws.cell(row=ri, column=ci, value=v)
                    cell.font = self.INDIC if kind in ("si", "ta") else self.BODY
                    cell.alignment, cell.border = self.WRAP, self.THIN
                    if kind == "input":
                        cell.fill = self.INPUT_FILL
                    elif kind == "flags" and v:
                        cell.fill = self.FLAG_FILL
            ws.row_dimensions[1].height = 32
            ws.freeze_panes = freeze
            last = max(2, len(data) + 1)
            ws.auto_filter.ref = f"A1:{get_column_letter(len(columns))}{last}"
            for ci, (head, _, _, kind) in enumerate(columns, 1):
                values = (lists or {}).get(head) or ('"OK,Change,Unsure"' if kind == "input" and head.endswith("review") else None)
                if values:
                    dv = DataValidation(type="list", formula1=values, allow_blank=True)
                    ws.add_data_validation(dv)
                    col = get_column_letter(ci)
                    dv.add(f"{col}2:{col}{last}")
            return ws

        def save(self, path):
            self.wb.save(path)

    return Book()


def lang_review_columns(extra=()):
    return [("Sinhala review", None, 10, "input"), ("Sinhala correction", None, 30, "input"),
            ("Tamil review", None, 10, "input"), ("Tamil correction", None, 30, "input"), *extra,
            ("Comment", None, 28, "input")]
