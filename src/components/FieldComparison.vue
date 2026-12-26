<script setup>
import { t } from '../i18n.js';
defineProps({ mine: { type: Object, required: true }, saved: { type: Object, required: true } });
</script>

<template>
  <div class="media-conflict">
    <section
      v-for="(value, label) in mine"
      :key="label"
      :class="{ 'conflict-changed': value !== saved[label] }"
    >
      <h4>
        {{ t(label) }} <span v-if="value !== saved[label]" class="badge">{{ t('Different') }}</span>
      </h4>
      <dl>
        <dt>{{ t('Your changes') }}</dt>
        <dd class="preserve-text">{{ value || t('Not recorded') }}</dd>
        <dt>{{ t('Saved version') }}</dt>
        <dd class="preserve-text">{{ saved[label] || t('Not recorded') }}</dd>
      </dl>
    </section>
  </div>
</template>
