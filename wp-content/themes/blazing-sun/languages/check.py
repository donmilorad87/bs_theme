#!/usr/bin/env python3
"""Lists translations whose placeholders or HTML tags differ from the original.

Usage: python3 check.py sr_RS.po
A translation that drops %s or changes <a href> breaks the page it is used on.
"""
import re
import subprocess
import sys

TOKEN = re.compile(r"%(?:\d+\$)?[sdf]|\{[a-z_]+\}|</?[a-z][a-z0-9]*")


def entries(path):
    """Yields (msgid, [msgstr, ...]) for every translated entry, via msgcat's normalised output."""
    text = subprocess.run(["msgcat", "--no-wrap", path], capture_output=True, text=True, check=True).stdout
    for block in text.split("\n\n"):
        fields = dict()
        key = None
        for line in block.splitlines():
            match = re.match(r'(msgid|msgid_plural|msgstr(?:\[\d+\])?) "(.*)"$', line)
            if match:
                key = match.group(1)
                fields[key] = match.group(2)
            elif key and line.startswith('"') and line.endswith('"'):
                # A string with a line break continues on the next lines even with --no-wrap.
                fields[key] += line[1:-1]
            else:
                key = None
        strings = [value for key, value in fields.items() if key.startswith("msgstr") and value]
        if fields.get("msgid") and strings:
            yield fields["msgid"], fields.get("msgid_plural"), strings


def main():
    bad = 0
    for msgid, plural, strings in entries(sys.argv[1]):
        wanted = sorted(TOKEN.findall(msgid))
        for index, text in enumerate(strings):
            # In a plural entry the singular form may leave the number out.
            expected = sorted(TOKEN.findall(plural)) if plural and index > 0 else wanted
            found = sorted(TOKEN.findall(text))
            if found != expected and not (plural and index == 0 and found == sorted(TOKEN.findall(plural))):
                bad += 1
                print(f"MISMATCH\n  msgid:  {msgid}\n  msgstr: {text}\n  expected {expected}, found {found}\n")
    print(f"{bad} problem(s)")
    return 1 if bad else 0


if __name__ == "__main__":
    sys.exit(main())
