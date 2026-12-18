#!/usr/bin/env python3
"""Compares a PHPUnit JUnit report with the failures known on the 3.4 line.

Many tests of the 3.4 line predate PHP 8 and fail there for reasons unrelated
to this fork's changes. They are listed, one "Class::method" per line, in
.github/known-failures/<Group>-<Name>.txt. A test that fails and is not listed
fails the build; listed tests that now pass are reported so the list can shrink.

Usage: check-known-failures.py <junit.xml> <known-failures.txt>
"""
import re
import sys
import xml.etree.ElementTree as ET


def failed_tests(junit_path):
    failed = set()
    for case in ET.parse(junit_path).getroot().iter('testcase'):
        if case.find('failure') is None and case.find('error') is None:
            continue
        name = re.sub(r' with data set .*$', '', case.get('name', ''))
        failed.add('%s::%s' % (case.get('class') or case.get('classname', ''), name))
    return failed


def main():
    junit_path, known_path = sys.argv[1], sys.argv[2]
    failed = failed_tests(junit_path)
    try:
        with open(known_path) as handle:
            known = {line.strip() for line in handle if line.strip() and not line.startswith('#')}
    except FileNotFoundError:
        known = set()

    for test in sorted(failed):
        print('FAILED: %s%s' % (test, '' if test in known else '  <-- not a known failure'))
    for test in sorted(known - failed):
        print('NOW PASSES (known failure): %s' % test)

    new = failed - known
    print('%d failed, %d known, %d new' % (len(failed), len(failed & known), len(new)))
    return 1 if new else 0


if __name__ == '__main__':
    sys.exit(main())
