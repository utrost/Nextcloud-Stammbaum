import { computed, ref } from 'vue';
import { api, userId } from './api.js';

export const davRoot = () =>
  `${window.OC?.getRootPath?.() || window.OC?.webroot || ''}/remote.php/dav/calendars/${encodeURIComponent(userId)}`;

async function discoverCollections(items, componentName, loadError) {
  const response = await fetch(`${davRoot()}/`, {
    method: 'PROPFIND',
    credentials: 'same-origin',
    headers: {
      Depth: '1',
      'Content-Type': 'application/xml; charset=utf-8',
      requesttoken: window.OC?.requestToken || document.getElementById('stammbaum-app')?.dataset.requestToken,
    },
    body: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><c:supported-calendar-component-set/></d:prop></d:propfind>',
  });
  if (response.status !== 207) throw new Error(loadError);
  const xml = new DOMParser().parseFromString(await response.text(), 'application/xml');
  if (xml.querySelector('parsererror')) throw new Error(loadError);
  const available = new Set();
  for (const node of xml.getElementsByTagNameNS('DAV:', 'response')) {
    const href = node.getElementsByTagNameNS('DAV:', 'href')[0]?.textContent || '';
    const path = new URL(href, window.location.origin).pathname;
    const uri = decodeURIComponent(path.replace(/\/$/, '').split('/').pop() || '');
    const components = [...node.getElementsByTagNameNS('urn:ietf:params:xml:ns:caldav', 'comp')];
    if (components.some((component) => component.getAttribute('name') === componentName)) available.add(uri);
  }
  return items.filter((item) => available.has(item.uri));
}

export function useCalendarCollections({ path, component, unavailable, loadError }) {
  const collections = ref([]),
    readOnlyCount = ref(0),
    nextCollectionPage = ref(null),
    collection = ref('');
  const selectedAudience = computed(
    () => collections.value.find((item) => item.uri === collection.value)?.audience || 'unknown',
  );

  async function loadCollections(page, current) {
    const result = await api(`${path}?page=${page}`);
    if (!current()) return false;
    if (!result.available) throw new Error(unavailable);
    const detected = await discoverCollections(
      [...result.items, ...(result.readOnlyItems || [])],
      component,
      loadError,
    );
    if (!current()) return false;
    const writable = detected.filter((item) => item.state !== 'read-only');
    if (page === 0) {
      collections.value = writable;
      readOnlyCount.value = detected.length - writable.length;
    } else {
      const seen = new Set(collections.value.map((item) => item.uri));
      collections.value = [...collections.value, ...writable.filter((item) => !seen.has(item.uri))];
      readOnlyCount.value += detected.length - writable.length;
    }
    nextCollectionPage.value = result.nextPage;
    if (!collections.value.some((item) => item.uri === collection.value)) {
      collection.value = collections.value[0]?.uri || '';
    }
    return true;
  }
  function clearCollections() {
    collections.value = [];
    readOnlyCount.value = 0;
    nextCollectionPage.value = null;
  }
  return {
    collections,
    readOnlyCount,
    nextCollectionPage,
    collection,
    selectedAudience,
    loadCollections,
    clearCollections,
  };
}
