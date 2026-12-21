'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');

const pluginRoot = path.resolve(__dirname, '../..');

const bundleGroups = [
  {
    label: 'assets/js',
    outputDir: 'assets/js',
    configNames: ['site', 'site-min'],
  },
  {
    label: 'assets/js-admin',
    outputDir: 'assets/js-admin',
    configNames: ['admin', 'admin-min'],
  },
];

/**
 * Rebuilds the committed site and admin bundles into a temporary directory,
 * leaving the committed files untouched.
 *
 * @param {string} buildRoot Temporary directory that receives the output.
 * @return {Promise<void>}
 */
function buildBundles(buildRoot) {
  // Required lazily so a checkout without dev dependencies fails with webpack's
  // own error instead of a module-not-found at file load time.
  const webpack = require('webpack');
  const configs = require(path.join(pluginRoot, 'webpack.config.js'))
    .filter((config) => bundleGroups.some((group) => group.configNames.includes(config.name)))
    .map((config) => ({
      ...config,
      watch: false,
      output: { ...config.output, path: path.join(buildRoot, config.name) },
    }));

  return new Promise((resolve, reject) => {
    webpack(configs, (error, stats) => {
      if (error) {
        reject(error);

        return;
      }

      if (stats.hasErrors()) {
        reject(new Error(stats.toString({ all: false, errors: true })));

        return;
      }

      resolve();
    });
  });
}

/**
 * Reads a bundle with normalized line endings so Git's CRLF checkout on
 * Windows does not look like a stale build.
 *
 * @param {string} file File to read.
 * @return {string} File contents with LF line endings.
 */
function readBundle(file) {
  return fs.readFileSync(file, 'utf8').replace(/\r\n/g, '\n');
}

/**
 * Collects the files webpack emitted for one bundle group, keyed by the output
 * directory it wrote.
 *
 * @param {string} buildRoot Build directory passed to buildBundles().
 * @param {object} group Bundle group being inspected.
 * @return {string[][]} Pairs of [outputSubdirectory, fileName], sorted by name.
 */
function emittedBundles(buildRoot, group) {
  const bundles = [];

  for (const name of group.configNames) {
    const dir = path.join(buildRoot, name);

    for (const file of fs.readdirSync(dir).sort()) {
      bundles.push([dir, file]);
    }
  }

  return bundles;
}

test('committed JS bundles match fresh builds from their sources', async (t) => {
  const buildRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'wppd-js-'));

  t.after(() => fs.rmSync(buildRoot, { recursive: true, force: true }));

  await buildBundles(buildRoot);

  const problems = [];

  for (const group of bundleGroups) {
    const bundles = emittedBundles(buildRoot, group);

    assert.ok(bundles.length > 0, `webpack produced no ${group.label} bundles`);

    for (const [builtDir, name] of bundles) {
      const built = readBundle(path.join(builtDir, name));
      const committed = path.join(pluginRoot, group.outputDir, name);

      if (!fs.existsSync(committed)) {
        problems.push(`${group.label}/${name} is missing`);

        continue;
      }

      if (built !== readBundle(committed)) {
        problems.push(`${group.label}/${name} is out of date`);
      }
    }
  }

  assert.deepEqual(
    problems,
    [],
    `Committed JS bundles do not match their sources:\n  ${problems.join('\n  ')}\n` +
    'Rebuild and commit them with: npx webpack --no-watch'
  );
});
