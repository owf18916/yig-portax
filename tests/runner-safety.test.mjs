import { test } from 'node:test'
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'

test('runner rejects effective child database override before tests start', () => {
  const result = spawnSync('php', ['tests/run-kian-disposable.php', 'sqlite',
    '--configuration=tests/support/unsafe-child-config.xml', '--list-tests'], { encoding: 'utf8' })
  const output = result.stdout + result.stderr
  assert.notEqual(result.status, 0)
  assert.match(output, /Unsafe child test configuration; tests were not started/)
  assert.doesNotMatch(output, /Verified PHPUnit child|Available tests/)
})
