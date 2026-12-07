#!/usr/bin/env python3
"""Validate the shipped unified catalogs using only the Python standard library.

Checks actual GNU gettext binary lookup against every PO translation, source-key
coverage and formatting arguments. Legacy module catalogs are not the runtime
catalogs of this package and are deliberately outside this test.
"""
from __future__ import annotations

import ast
import gettext
import re
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
DOMAIN = "taxocommerce-vocabulary-pro"
LOCALES = ("es_ES", "en_US", "fr_FR", "de_DE", "nl_NL")
FORMAT = re.compile(r"(?<!%)%(?!%)(?:\d+\$)?[-+0 ]*(?:\d+)?(?:\.\d+)?[bcdeEfFgGosuxX]")
PHP_TOKEN = re.compile(
    r'''(?P<space>\s+)|(?P<comment>/\*.*?\*/|//[^\n]*|\#[^\n]*)|'''
    r'''(?P<string>'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")|'''
    r'''(?P<word>[A-Za-z_\\][A-Za-z_0-9\\]*)|(?P<punct>.)''',
    re.S,
)
GETTEXT = {
    "__": (0, None, None, 1), "_e": (0, None, None, 1),
    "esc_attr__": (0, None, None, 1), "esc_attr_e": (0, None, None, 1),
    "esc_html__": (0, None, None, 1), "esc_html_e": (0, None, None, 1),
    "_x": (0, None, 1, 2), "_ex": (0, None, 1, 2),
    "esc_attr_x": (0, None, 1, 2), "esc_html_x": (0, None, 1, 2),
    "_n": (0, 1, None, 3), "_nx": (0, 1, 3, 4),
    "_n_noop": (0, 1, None, 2), "_nx_noop": (0, 1, 2, 3),
}


def read_po(path: Path) -> dict:
    """Read PO directives independently of the library used to compile the MO."""
    entries = {}
    current = {}
    field = None

    def finish():
        if "msgid" not in current:
            return
        key = (current.get("msgctxt"), current["msgid"])
        assert key not in entries, f"Duplicate PO key in {path.name}: {key}"
        entries[key] = current.copy()

    for line in path.read_text(encoding="utf-8").splitlines() + [""]:
        line = line.strip()
        if not line:
            finish()
            current, field = {}, None
        elif line.startswith("#~"):
            raise AssertionError(f"Obsolete entry in unified catalog {path.name}")
        elif line.startswith("#, "):
            assert "fuzzy" not in line.split(", ")[1:], f"Fuzzy translation in {path.name}"
        elif line.startswith("#"):
            continue
        elif line.startswith('"'):
            assert field, f"Orphan continuation in {path.name}"
            current[field] += ast.literal_eval(line)
        else:
            field, value = line.split(" ", 1)
            assert field in {"msgctxt", "msgid", "msgid_plural", "msgstr"} or re.fullmatch(r"msgstr\[\d+\]", field)
            current[field] = ast.literal_eval(value)
    return entries


def php_literal(tokens):
    if not tokens or len(tokens) % 2 == 0:
        return None
    result = ""
    for index, (kind, value) in enumerate(tokens):
        if index % 2:
            if value != ".":
                return None
            continue
        if kind != "string":
            return None
        if value[0] == "'":
            result += re.sub(r"\\(['\\])", lambda m: m.group(1), value[1:-1])
        else:
            escapes = {"n": "\n", "r": "\r", "t": "\t", "v": "\v", "e": "\x1b", "f": "\f", "$": "$", '"': '"', "\\": "\\"}
            result += re.sub(r"\\(.)", lambda m: escapes.get(m.group(1), "\\" + m.group(1)), value[1:-1])
    return result


def source_keys():
    keys = set()
    for path in ROOT.rglob("*.php"):
        if "tests" in path.relative_to(ROOT).parts:
            continue
        tokens = [(m.lastgroup, m.group()) for m in PHP_TOKEN.finditer(path.read_text(encoding="utf-8"))
                  if m.lastgroup not in ("space", "comment")]
        for index, (kind, value) in enumerate(tokens):
            name = value.lstrip("\\")
            if kind != "word" or name not in GETTEXT or index + 1 >= len(tokens) or tokens[index + 1][1] != "(":
                continue
            args, depth = [[]], 1
            for token in tokens[index + 2:]:
                if token[0] == "punct":
                    if token[1] in "([{":
                        depth += 1
                    elif token[1] in ")]}":
                        depth -= 1
                        if depth == 0:
                            break
                    elif token[1] == "," and depth == 1:
                        args.append([])
                        continue
                args[-1].append(token)
            singular, plural, context, domain = GETTEXT[name]
            assert len(args) > domain, f"Missing gettext domain: {path.name}"
            assert php_literal(args[domain]) == DOMAIN, f"Wrong gettext domain: {path.name}"
            text = php_literal(args[singular])
            assert text is not None, f"Non-literal gettext key: {path.name}"
            key = (php_literal(args[context]) if context is not None else None, text)
            keys.add(key)
    return keys


def main():
    pot = read_po(ROOT / "languages" / f"{DOMAIN}.pot")
    template = set(pot) - {(None, "")}
    source = source_keys()
    assert source <= template, f"Missing source keys: {source - template}"
    for locale in LOCALES:
        po = read_po(ROOT / "languages" / f"{DOMAIN}-{locale}.po")
        assert set(po) - {(None, "")} == template, f"POT/PO key mismatch: {locale}"
        with (ROOT / "languages" / f"{DOMAIN}-{locale}.mo").open("rb") as handle:
            mo = gettext.GNUTranslations(handle)
        assert mo.info().get("language") == locale, f"Wrong MO locale: {locale}"
        assert mo.info().get("x-domain") == DOMAIN, f"Wrong MO domain: {locale}"
        expected = {}
        for (context, text), entry in po.items():
            lookup = (context + "\x04" if context else "") + text
            if "msgid_plural" in entry:
                assert entry["msgid_plural"] == pot[(context, text)]["msgid_plural"]
                for number in (0, 1):
                    translation = entry.get(f"msgstr[{number}]", "")
                    assert translation, f"Missing plural translation: {locale}: {text}"
                    original = text if number == 0 else entry["msgid_plural"]
                    assert sorted(FORMAT.findall(original)) == sorted(FORMAT.findall(translation)), f"Plural formatting mismatch: {locale}: {text}"
                    expected[(lookup, number)] = translation
            else:
                translation = entry.get("msgstr", "")
                assert translation, f"Empty translation: {locale}: {text}"
                if text:
                    assert sorted(FORMAT.findall(text)) == sorted(FORMAT.findall(translation)), f"Formatting mismatch: {locale}: {text}"
                expected[lookup] = translation
        assert mo._catalog == expected, f"PO/MO key or translation mismatch: {locale}"
        print(f"PASS {locale}: {len(template)} complete entries; PO/MO exact parity")
    print(f"PASS source coverage: {len(source)} current gettext keys in the unified domain")


if __name__ == "__main__":
    main()
