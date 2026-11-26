"""Product XML Feeds Pro: builds the scoped SFTP library in includes/pro/v2/lib (tests/ is not shipped).

Usage, after `composer require phpseclib/phpseclib:~3.0 paragonie/constant_time_encoding:^2.7` in an empty folder:
    python -I scope-phpseclib.py <that folder>/vendor <plugin root>

Copies phpseclib 3 and paragonie/constant_time_encoding 2 into includes/pro/v2/lib and moves their root namespaces
under Alg_WC_PXF_Vendor, so another plugin's copy of phpseclib can never clash with ours. Old lib folders are replaced.
"""
import os
import re
import shutil
import sys

PREFIX = 'Alg_WC_PXF_Vendor'
NAMES = ('phpseclib3', 'ParagonIE')
BS = '\\\\'  # One literal backslash in a regex.
# A root namespace name, after 0 to 2 backslashes, followed by 1 or 2 backslashes and a letter (code, strings, docs).
PATTERN = re.compile(
    '(?<![A-Za-z0-9_' + BS + '])((?:' + BS + '){0,2})(' + '|'.join(NAMES) + ')(?=((?:' + BS + '){1,2})[A-Za-z])'
)


def scope(text):
    def repl(m):
        return m.group(1) + PREFIX + m.group(3) + m.group(2)
    return PATTERN.sub(repl, text)


def copy_tree(src, dst):
    if os.path.isdir(dst):
        shutil.rmtree(dst)
    for root, _dirs, files in os.walk(src):
        rel = os.path.relpath(root, src)
        out = os.path.join(dst, rel) if rel != '.' else dst
        os.makedirs(out, exist_ok=True)
        for name in files:
            with open(os.path.join(root, name), 'rb') as fh:
                data = fh.read()
            if name.endswith('.php'):
                data = scope(data.decode('utf-8')).encode('utf-8')
            with open(os.path.join(out, name), 'wb') as fh:
                fh.write(data)


def main():
    vendor, plugin = sys.argv[1], sys.argv[2]
    lib = os.path.join(plugin, 'includes', 'pro', 'v2', 'lib')
    seclib = os.path.join(vendor, 'phpseclib', 'phpseclib')
    cte = os.path.join(vendor, 'paragonie', 'constant_time_encoding')
    copy_tree(os.path.join(seclib, 'phpseclib'), os.path.join(lib, 'phpseclib'))
    # bootstrap.php only checks mbstring.func_overload on PHP 7; lib/autoload.php does the same check.
    os.remove(os.path.join(lib, 'phpseclib', 'bootstrap.php'))
    shutil.copyfile(os.path.join(seclib, 'LICENSE'), os.path.join(lib, 'phpseclib', 'LICENSE'))
    copy_tree(os.path.join(cte, 'src'), os.path.join(lib, 'constant-time-encoding'))
    shutil.copyfile(os.path.join(cte, 'LICENSE.txt'), os.path.join(lib, 'constant-time-encoding', 'LICENSE.txt'))


if __name__ == '__main__':
    main()
