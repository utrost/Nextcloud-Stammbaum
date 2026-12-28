"""Install a verified runtime archive into a supported Nextcloud test container."""
import argparse
import base64
import hashlib
import json
import subprocess
import tarfile
import xml.etree.ElementTree as ET
from pathlib import Path

from fixture import profiles, read_fixture

parser = argparse.ArgumentParser()
parser.add_argument('--container', choices=['nextcloud', *(profile['container'] for profile in profiles.values())])
args = parser.parse_args()
container = args.container or read_fixture()['container']
root = Path(__file__).resolve().parents[1]
version = json.loads((root / 'package.json').read_text())['version']
archive = root / 'build' / f'stammbaum-{version}.tar.gz'
expected = archive.with_suffix(archive.suffix + '.sha256').read_text().split()[0]
assert hashlib.sha256(archive.read_bytes()).hexdigest() == expected
with tarfile.open(archive) as tar:
    assert all(m.isfile() and m.name.startswith('stammbaum/') and '..' not in Path(m.name).parts for m in tar.getmembers())
    assert not any(part in Path(n).parts for n in tar.getnames() for part in ['node_modules', '.git', 'docs', 'tests'])
    info = ET.parse(tar.extractfile('stammbaum/appinfo/info.xml')).getroot()
    assert info.findtext('id') == 'stammbaum' and info.findtext('version') == version
    supported = info.find('dependencies/nextcloud').attrib

def run(command, capture=False):
    result = subprocess.run(command, check=True, text=True, capture_output=capture)
    return result.stdout if capture else None

def occ(*command, capture=False):
    return run(['docker', 'exec', '-u', 'www-data', container, 'php', 'occ', *command], capture)

before = json.loads(occ('status', '--output=json', capture=True))
assert before['installed'] and not before['maintenance'] and not before['needsDbUpgrade'], 'Resolve the existing host state first.'
major = int(before['version'].split('.', 1)[0])
assert int(supported['min-version']) <= major <= int(supported['max-version']), (
    f'The package does not support Nextcloud {major}.'
)
apps_before = json.loads(occ('app:list', '--output=json', capture=True))
run(['docker', 'cp', str(archive), container + ':/tmp/stammbaum-package.tar.gz'])
run(['docker', 'exec', '-u', 'root', container, 'sh', '-c',
     'mkdir -p /var/www/html/custom_apps && tar -xzf /tmp/stammbaum-package.tar.gz -C /var/www/html/custom_apps && chown -R www-data:www-data /var/www/html/custom_apps/stammbaum'])
occ('app:enable', 'stammbaum')
# Public NC32+ API runs only this app's migrations; no global upgrade or maintenance toggle.
upgrade = "define('OC_CONSOLE',true);require '/var/www/html/lib/base.php';$apps=\\OCP\\Server::get(\\OCP\\App\\IAppManager::class);if($apps->isUpgradeRequired('stammbaum')&&!$apps->upgradeApp('stammbaum')){exit(1);}echo 'Stammbaum schema current.'.PHP_EOL;"
run(['docker', 'exec', '-u', 'www-data', container, 'php', '-r', upgrade])
run(['docker', 'exec', '-u', 'root', container, 'apachectl', '-k', 'graceful'])
# A concurrent host job lookup can discard a newly registered job when the app
# is temporarily unavailable during upgrade. Resolve and reconcile only our own
# declared jobs in a fresh post-upgrade process, after the new code is loadable.
job_classes = [entry.text for entry in info.findall('./background-jobs/job')]
assert all(name.startswith('OCA\\Stammbaum\\') for name in job_classes)
jobs_json = json.dumps(job_classes)
jobs_encoded = base64.b64encode(jobs_json.encode()).decode()
verify_jobs = (
    "define('OC_CONSOLE',true);require '/var/www/html/lib/base.php';"
    "$app=new \\OCA\\Stammbaum\\AppInfo\\Application();"
    "$jobs=\\OCP\\Server::get(\\OCP\\BackgroundJob\\IJobList::class);"
    f"foreach(json_decode(base64_decode('{jobs_encoded}'),true) as $class){{"
    "$job=$app->getContainer()->get($class);"
    "if(!($job instanceof \\OCP\\BackgroundJob\\IJob))throw new RuntimeException('Invalid Stammbaum job');"
    "$jobs->add($class);if(!$jobs->has($class,null))throw new RuntimeException('Stammbaum job registration failed');}"
    "echo 'Stammbaum background jobs resolved and registered.'.PHP_EOL;"
)
run(['docker', 'exec', '-u', 'www-data', container, 'php', '-r', verify_jobs])
after = json.loads(occ('status', '--output=json', capture=True))
apps_after = json.loads(occ('app:list', '--output=json', capture=True))
assert not after['maintenance'] and not after['needsDbUpgrade']
assert after['version'] == before['version']
for group in ['enabled', 'disabled']:
    assert {k:v for k,v in apps_before.get(group, {}).items() if k != 'stammbaum'} == {k:v for k,v in apps_after.get(group, {}).items() if k != 'stammbaum'}, 'A sibling app changed during deployment; inspect the concurrent change.'
assert apps_after['enabled']['stammbaum'] == version
record = {'version': version, 'sha256': expected, 'container': container, 'before': before, 'after': after, 'sibling_apps_unchanged': True, 'background_jobs_verified': job_classes}
(root / 'build' / f'deployment-{container}.json').write_text(json.dumps(record, indent=2) + '\n')
print(f'Installed {version} into {container}; archive SHA256 {expected}')
print('Nextcloud healthy; sibling app enablement and versions unchanged.')
