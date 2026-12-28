"""Known disposable fixture profiles shared by package and browser tooling."""
from pathlib import Path
import json

root = Path(__file__).resolve().parents[1]
state = root / 'build/test-instance.json'
profiles = json.loads((root / 'tests/fixtures/nextcloud-containers.json').read_text())
fixture_keys = ('container', 'database', 'network', 'baseURL')


def read_fixture():
    fixture = json.loads(state.read_text())
    if fixture.get('user') != 'stb_owner' or not any(
        all(fixture.get(key) == profile[key] for key in fixture_keys)
        for profile in profiles.values()
    ):
        raise SystemExit('Expected the dedicated fictional Nextcloud fixture.')
    return fixture
