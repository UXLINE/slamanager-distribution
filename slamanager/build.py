"""Reproduce the two installable archives from the source tree."""
# SPDX-License-Identifier: GPL-3.0-or-later

import hashlib
import io
import tarfile
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent
VERSION = '2.0.3-rc.1'
# The Marketplace lists the latest public release until the candidate is published.
MARKETPLACE_VERSION = '2.0.2' if '-rc.' in VERSION else VERSION
TARGET = ROOT / 'build'
RUNTIME = {
    'setup.php', 'hook.php', 'logo.png', 'README.md', 'LICENSE', 'CHANGELOG.md', 'SECURITY.md',
    'examples', 'front', 'inc', 'public', 'sql', 'src', 'templates',
}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def check_metadata(source):
    if f"const PLUGIN_SLAMANAGER_VERSION = '{VERSION}';".encode() not in source['setup.php']:
        raise ValueError('Inconsistent plugin package version')
    logo = source['logo.png']
    if not logo.startswith(b'\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR') or not logo.endswith(b'IEND\xae\x42\x60\x82'):
        raise ValueError('Invalid logo.png')
    xml = source['slamanager.xml']
    manifest = ET.fromstring(xml)
    public = ROOT.parent / 'slamanager.xml'
    if public.exists() and public.read_bytes() != xml:
        raise ValueError('Public and packaged manifests differ')
    repo = 'UXLINE/slamanager-distribution'
    image = f'https://raw.githubusercontent.com/{repo}/refs/heads/main/slamanager/logo.png'
    download = (f'https://github.com/{repo}/releases/download/{MARKETPLACE_VERSION}/'
                f'glpi-slamanager-{MARKETPLACE_VERSION}.tar.bz2')
    if [tag.text for tag in manifest.findall('logo')] != [image]:
        raise ValueError('Missing or inconsistent Marketplace logo')
    if (manifest.findtext('key') != 'slamanager'
            or manifest.findtext('versions/version/num') != MARKETPLACE_VERSION
            or manifest.findtext('download') != download
            or manifest.findtext('versions/version/download_url') != download):
        raise ValueError('Inconsistent Marketplace version or download')


def assemble():
    source = {}
    manifest = (ROOT / 'MANIFEST.sha256').read_text(encoding='utf-8')
    for line in manifest.splitlines():
        expected, name = line.split('  ', 1)
        path = ROOT / name
        if path.is_symlink() or not path.resolve().is_relative_to(ROOT) or name in source:
            raise ValueError(name)
        data = path.read_bytes()
        if digest(data) != expected:
            raise ValueError(f'Checksum failed for {name}')
        source[name] = data
    if not RUNTIME.issubset({name.split('/')[0] for name in source}):
        raise ValueError('Incomplete release tree')
    check_metadata(source)
    runtime = {name: data for name, data in source.items() if name.split('/')[0] in RUNTIME}
    runtime['MANIFEST.sha256'] = ''.join(
        f'{digest(data)}  {name}\n' for name, data in sorted(runtime.items())
    ).encode()
    return {'slamanager/' + key: data for key, data in runtime.items()}


def build():
    files = assemble()
    TARGET.mkdir(exist_ok=False)
    zip_path = TARGET / f'slamanager-{VERSION}.zip'
    tar_path = TARGET / f'glpi-slamanager-{VERSION}.tar.bz2'
    with zipfile.ZipFile(zip_path, 'x') as zip_out, tarfile.open(
        tar_path, 'x:bz2', format=tarfile.USTAR_FORMAT
    ) as tar_out:
        for name, data in sorted(files.items()):
            entry = zipfile.ZipInfo(name, date_time=(2026, 12, 23, 12, 0, 0))
            entry.external_attr = 0o100644 << 16
            zip_out.writestr(entry, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
            member = tarfile.TarInfo(name)
            member.size, member.mtime, member.mode = len(data), 1798027200, 0o644
            tar_out.addfile(member, io.BytesIO(data))
    with zipfile.ZipFile(zip_path) as archive, tarfile.open(tar_path) as tar:
        if {n: archive.read(n) for n in archive.namelist()} != files:
            raise ValueError('ZIP verification failed')
        if {m.name: tar.extractfile(m).read() for m in tar} != files:
            raise ValueError('TAR verification failed')
    for artifact in (zip_path, tar_path):
        print(digest(artifact.read_bytes()), artifact.name)


if __name__ == '__main__':
    build()
