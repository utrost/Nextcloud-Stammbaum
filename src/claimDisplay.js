import { t } from './i18n.js';
import { dateText, personName } from './domain.js';

export const claimName = (k) =>
  t(
    {
      name: 'Name assertion',
      birth_date: 'Birth date',
      death_date: 'Death date',
      birth_place: 'Birth place',
      death_place: 'Death place',
    }[k] || k,
  );
export const claimValue = (c) =>
  c.kind === 'name'
    ? personName(c.value, t('Unnamed person'))
    : c.kind.endsWith('_date')
      ? dateText(c.value)
      : c.value;
