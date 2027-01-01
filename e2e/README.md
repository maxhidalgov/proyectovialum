# Pruebas de pantalla (navegador real)

Recorren la app como una persona —con clics y escritura en Chrome— y sacan capturas de cada paso.
Todo ocurre en un entorno **desechable**: no tocan tu base local ni producción, y Bsale es falso.

## Uso

```
cd e2e
npm install          # solo la primera vez (baja Playwright, ~10 MB; usa el Chrome ya instalado)
npm run probar       # levanta todo, corre las pruebas y lo apaga todo al terminar
```

- `node run.mjs --build` fuerza recompilar el frontend (normalmente se recompila solo si cambió `vuexy-frontend/src`).
- `node run.mjs nota` corre solo las pruebas cuyo nombre contenga "nota".
- `node run.mjs --ui` muestra la ventana del navegador mientras prueba.
- Las capturas quedan en `e2e/capturas/`; si algo falla, el informe con fotos y traza queda en `e2e/informe/` (`npx playwright show-report informe`).

## Qué levanta (y apaga) cada vez

| Cosa | Puerto | Detalle |
|---|---|---|
| MariaDB propia | 3399 | datos en `e2e/.data/`; se recrea limpia en cada corrida (estructura de `fixtures/schema.sql` + migraciones nuevas + `fixtures/seed.php`) |
| API Laravel | 8092 | con variables de entorno que apuntan a la base de pruebas |
| Bsale falso | 8093 | registra lo que se le envía; las pruebas lo consultan |
| Frontend compilado | 5199 | `e2e/.dist/` |

No usa los puertos 8000 ni 5173 (tus servidores). El frontend tiene escrito `localhost:8000` como API; las pruebas
redirigen esas llamadas a la API de pruebas (ver `tests/base.js`). Cualquier intento de hablar con producción o Bsale real
hace fallar la prueba.

## Requisitos

- Windows con XAMPP (se usa `C:/xampp/mysql/bin`; otra ruta con `E2E_MYSQL_BIN`), PHP en el PATH (`E2E_PHP` para otra ruta) y Chrome instalado (`E2E_NAVEGADOR=msedge` para Edge).
- Carpeta `vendor/` completa y `vuexy-frontend/node_modules` (en una copia de trabajo `git worktree` se reutiliza la de la carpeta principal).

## Agregar una prueba nueva

1. Crea `tests/<algo>.spec.js` e importa `test`, `expect`, `foto` de `./base.js` (ya entra con sesión iniciada).
2. Si necesita datos, agrégalos en `fixtures/seed.php`.
3. Si cambia la estructura de la base, regenera `fixtures/schema.sql` (`mysqldump --no-data`) o basta con que la migración nueva exista: se aplica sola.
