import { fixtureExec } from './fixture-runtime.js';
// This helper is deliberately pinned to the disposable fixture.
export function fixtureDatabase(sql, params = [], read = false) {
  const outcome = fixtureExec(
    [
      'php',
      '-r',
      `
    define('OC_CONSOLE', true);
    require '/var/www/html/lib/base.php';
    $request = json_decode(file_get_contents('php://stdin'), true, 32, JSON_THROW_ON_ERROR);
    $db = \\OCP\\Server::get(\\OCP\\IDBConnection::class);
    $result = $request['read']
      ? $db->executeQuery($request['sql'], $request['params'])->fetchAllAssociative()
      : $db->executeStatement($request['sql'], $request['params']);
    echo json_encode($result, JSON_THROW_ON_ERROR);
  `,
    ],
    { input: JSON.stringify({ sql, params, read }) },
  );
  return JSON.parse(outcome);
}
