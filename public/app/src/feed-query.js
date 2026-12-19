function buildFilterParams({ score, strategie, datum }) {
  const params = new URLSearchParams();
  const scoreValue = Number.parseFloat(score);
  if (!Number.isNaN(scoreValue) && scoreValue > 0) {
    params.set('score', scoreValue.toString());
  }

  if (strategie) {
    params.set('strategie', strategie);
  }

  if (datum) {
    params.set('datum', datum);
  }

  return params;
}

export function buildFeedQueryParams(filters) {
  const params = buildFilterParams(filters);
  params.set('limit', '24');

  return params;
}

export function buildDetailQueryParams(filters) {
  const params = buildFilterParams(filters);
  params.set('felder', 'basis,zeit,galerie,slideshow');
  params.set('metaFelder', 'basis');

  return params;
}
