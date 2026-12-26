import { computed, ref } from 'vue';
import { api } from './api.js';
import { t } from './i18n.js';

const emptyGraph = () => ({ people: [], relations: [], limited: false, focusId: null });
const initialCamera = () => ({ x: 20, y: 20, zoom: 1 });

export function useGraphWorkspace(tree) {
  const graph = ref(emptyGraph()),
    graphLoading = ref(false),
    graphError = ref(''),
    selected = ref(null),
    focus = ref(''),
    expansions = ref([]),
    graphTextView = ref(false),
    mode = ref('family'),
    up = ref(3),
    down = ref(2),
    camera = ref(initialCamera()),
    cameraReady = ref(false),
    branches = ref([]);
  let generation = 0;
  const expandableSelection = computed(() => {
    const id = selected.value?.id;
    return !graphError.value && id && graph.value.boundaryIds?.includes(id) && !expansions.value.includes(id);
  });
  const selectedOnBranch = computed(() =>
    graph.value.people.some((person) => person.id === selected.value?.id),
  );

  function setCamera(value) {
    camera.value = value;
    cameraReady.value = true;
  }
  function clearGraph() {
    generation++;
    graph.value = emptyGraph();
    graphLoading.value = false;
    graphError.value = '';
  }
  function resetGraphWorkspace() {
    clearGraph();
    selected.value = null;
    focus.value = '';
    camera.value = initialCamera();
    cameraReady.value = false;
    branches.value = [];
    expansions.value = [];
    graphTextView.value = false;
  }
  function isCurrentGraph(result) {
    return !!result && result.treeId === tree.value?.id && result.generation === generation;
  }
  async function loadGraph() {
    const treeId = tree.value?.id;
    if (!treeId) return null;
    const result = { treeId, generation: ++generation, ok: false, status: 0 };
    graphLoading.value = true;
    graphError.value = '';
    try {
      const query = new URLSearchParams({
        focus: focus.value,
        mode: mode.value,
        up: up.value,
        down: down.value,
      });
      for (const id of expansions.value) query.append('expand[]', id);
      const data = await api(`/trees/${treeId}/graph?${query}`);
      if (!isCurrentGraph(result)) return null;
      graph.value = data;
      result.ok = true;
    } catch (error) {
      if (!isCurrentGraph(result)) return null;
      result.status = error.status || 0;
      graphError.value = t(error.message);
      graph.value = emptyGraph();
    } finally {
      if (isCurrentGraph(result)) graphLoading.value = false;
    }
    return result;
  }
  function startBranch(id, view) {
    if (focus.value) {
      branches.value = [
        ...branches.value.slice(-29),
        {
          focus: focus.value,
          selected: selected.value?.id,
          mode: mode.value,
          up: up.value,
          down: down.value,
          camera: { ...camera.value },
          expansions: [...expansions.value],
          textView: graphTextView.value,
        },
      ];
    }
    focus.value = id;
    expansions.value = [];
    if (view) setProjection(view);
  }
  function setProjection(view) {
    mode.value = view.mode;
    up.value = view.up;
    down.value = view.down;
  }
  function takePreviousBranch() {
    const prior = branches.value.pop();
    if (!prior) return null;
    focus.value = prior.focus;
    setProjection(prior);
    expansions.value = [...prior.expansions];
    graphTextView.value = prior.textView;
    return prior;
  }

  return {
    graph,
    graphLoading,
    graphError,
    selected,
    focus,
    expansions,
    graphTextView,
    mode,
    up,
    down,
    camera,
    cameraReady,
    branches,
    expandableSelection,
    selectedOnBranch,
    setCamera,
    clearGraph,
    resetGraphWorkspace,
    loadGraph,
    isCurrentGraph,
    startBranch,
    takePreviousBranch,
  };
}
