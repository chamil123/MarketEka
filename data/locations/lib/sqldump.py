"""Reads the INSERT rows of a simple MySQL dump (as in the madurapa dataset)
into a list of dicts. Handles quoted strings with backslash escapes and NULL.
Only data is read; no SQL is executed."""
import re


def _values(body):
    rows, row, i, n = [], [], 0, len(body)
    while i < n:
        ch = body[i]
        if ch == "(":
            row, i = [], i + 1
            while True:
                while body[i] in " \t\r\n":
                    i += 1
                if body[i] == "'":
                    i += 1
                    buf = []
                    while True:
                        c = body[i]
                        if c == "\\":
                            nxt = body[i + 1]
                            buf.append({"n": "\n", "r": "\r", "t": "\t", "0": "\0"}.get(nxt, nxt))
                            i += 2
                        elif c == "'":
                            if body[i + 1] == "'":
                                buf.append("'")
                                i += 2
                            else:
                                i += 1
                                break
                        else:
                            buf.append(c)
                            i += 1
                    row.append("".join(buf))
                else:
                    m = re.match(r"[^,)\s]+", body[i:])
                    tok = m.group(0)
                    row.append(None if tok.upper() == "NULL" else tok)
                    i += len(tok)
                while body[i] in " \t\r\n":
                    i += 1
                if body[i] == ",":
                    i += 1
                    continue
                if body[i] == ")":
                    i += 1
                    rows.append(row)
                    break
                raise ValueError(f"unexpected {body[i]!r} at {i}")
        else:
            i += 1
            if ch == ";":
                break
    return rows


def read_inserts(path, table):
    text = open(path, encoding="utf-8").read()
    out = []
    for m in re.finditer(r"INSERT INTO `" + re.escape(table) + r"` \(([^)]*)\) VALUES", text):
        cols = [c.strip().strip("`") for c in m.group(1).split(",")]
        for row in _values(text[m.end():]):
            if len(row) != len(cols):
                raise ValueError(f"{table}: row has {len(row)} values, expected {len(cols)}: {row}")
            out.append(dict(zip(cols, row)))
    return out
