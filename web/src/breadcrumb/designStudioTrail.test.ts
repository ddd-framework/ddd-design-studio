import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
  buildDesignStudioTrail,
  collapsedTrailLevels,
  GROUP_ANCHOR_PREFIX,
  groupAnchorId,
  trailKeyOf,
} from './designStudioTrail.ts';

const paths = {
  overview: () => '/design',
  project: (projectKey: string) => `/design/${projectKey}`,
  canvas: (projectKey: string, canvasKey: string) => `/design/${projectKey}/${canvasKey}`,
};
const texts = { breadcrumbStudio: 'Design Studio' };

const project = { projectKey: 'app', label: 'App' };
const canvas = { canvasKey: 'onboarding', label: 'Onboarding', code: 'APP ONB' };
const group = { groupKey: 'flows', label: 'Flows' };
const board = { boardKey: 'welcome.html', title: 'Welcome', code: 'APP ONB-W2' };

const shape = (trail: ReturnType<typeof buildDesignStudioTrail>) =>
  trail.map(level => [level.kind, level.label, level.href, level.isCurrent]);

describe('buildDesignStudioTrail', () => {
  it('the project page: Design Studio › project, the project current', () => {
    assert.deepEqual(shape(buildDesignStudioTrail({ project }, paths, texts)), [
      ['studio', 'Design Studio', '/design', false],
      ['project', 'App', null, true],
    ]);
  });

  it('a canvas without a group and without a board: no group level, the canvas current', () => {
    assert.deepEqual(shape(buildDesignStudioTrail({ project, canvas, group: null, board: null }, paths, texts)), [
      ['studio', 'Design Studio', '/design', false],
      ['project', 'App', '/design/app', false],
      ['canvas', 'Onboarding', null, true],
    ]);
  });

  it('a canvas in a group: the group links to its anchor on the start page', () => {
    const trail = buildDesignStudioTrail({ project, canvas, group }, paths, texts);
    assert.deepEqual(shape(trail), [
      ['studio', 'Design Studio', '/design', false],
      ['project', 'App', '/design/app', false],
      ['group', 'Flows', `/design#${GROUP_ANCHOR_PREFIX}app_flows`, false],
      ['canvas', 'Onboarding', null, true],
    ]);
    assert.equal(groupAnchorId('app', 'flows'), 'design-studio-group-app_flows');
    assert.equal(trail[3].code, 'APP ONB');
  });

  it('group anchors: distinct for keys with dashes, safe for any characters', () => {
    assert.notEqual(groupAnchorId('a-b', 'c'), groupAnchorId('a', 'b-c'));
    assert.equal(groupAnchorId('my app', 'flows#1/"x"'), 'design-studio-group-my-app_flows-1--x-');
    assert.match(groupAnchorId('ä <b>', '?&'), /^[a-zA-Z0-9_-]+$/);
  });

  it('a selected or open board: code and title, the canvas becomes a link', () => {
    const trail = buildDesignStudioTrail({ project, canvas, group, board }, paths, texts);
    assert.deepEqual(shape(trail).slice(3), [
      ['canvas', 'Onboarding', '/design/app/onboarding', false],
      ['board', 'APP ONB-W2 · Welcome', null, true],
    ]);
    assert.equal(trail[4].boardKey, 'welcome.html');
    assert.equal(trail[4].code, 'APP ONB-W2');
    assert.deepEqual(
      trail.map(level => level.key),
      ['studio', 'project:app', 'group:app/flows', 'canvas:app/onboarding', 'board:welcome.html']
    );
  });

  it('labels fall back to the keys; a board without a code shows its title alone', () => {
    const trail = buildDesignStudioTrail(
      {
        project: { projectKey: 'app' },
        group: { groupKey: 'flows' },
        canvas: { canvasKey: 'onboarding' },
        board: { boardKey: 'welcome.html', title: 'Welcome', code: null },
      },
      paths,
      texts
    );
    assert.deepEqual(
      trail.map(level => level.label),
      ['Design Studio', 'app', 'flows', 'onboarding', 'Welcome']
    );
    assert.equal(buildDesignStudioTrail({ project, canvas, board: { boardKey: 'x.html' } }, paths, texts)[3].label, 'x.html');
  });

  it('only the last level is current and has no link', () => {
    const trail = buildDesignStudioTrail({ project, canvas, group, board }, paths, texts);
    assert.deepEqual(trail.map(level => level.isCurrent), [false, false, false, false, true]);
    assert.ok(trail.slice(0, -1).every(level => typeof level.href === 'string'));
  });
});

describe('collapsedTrailLevels', () => {
  it('folds the levels between the first and the last', () => {
    const full = buildDesignStudioTrail({ project, canvas, group, board }, paths, texts);
    assert.deepEqual(
      collapsedTrailLevels(full).map(level => level.kind),
      ['project', 'group', 'canvas']
    );
    const canvasOnly = buildDesignStudioTrail({ project, canvas }, paths, texts);
    assert.deepEqual(
      collapsedTrailLevels(canvasOnly).map(level => level.kind),
      ['project']
    );
    assert.deepEqual(collapsedTrailLevels(buildDesignStudioTrail({ project }, paths, texts)), []);
  });
});

describe('trailKeyOf', () => {
  it('changes with a level, a label or a link, not otherwise', () => {
    const withoutBoard = buildDesignStudioTrail({ project, canvas }, paths, texts);
    const again = buildDesignStudioTrail({ project, canvas }, paths, texts);
    const withBoard = buildDesignStudioTrail({ project, canvas, board }, paths, texts);
    const renamed = buildDesignStudioTrail({ project: { projectKey: 'app', label: 'App 2' }, canvas }, paths, texts);
    assert.equal(trailKeyOf(withoutBoard), trailKeyOf(again));
    assert.notEqual(trailKeyOf(withoutBoard), trailKeyOf(withBoard));
    assert.notEqual(trailKeyOf(withoutBoard), trailKeyOf(renamed));
    assert.equal(trailKeyOf([]), '');
  });
});
