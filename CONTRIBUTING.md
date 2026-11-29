# Cómo contribuir a MT Feed Socios

Este es el código de un plugin propio de [MasterTutoriales](https://mastertutoriales.com). El repositorio es público: cualquiera puede leer el código y proponer mejoras con una issue, pero solo el equipo de MT publica cambios. Estas reglas valen para todos.

## Antes de empezar

- Abre una issue que explique el problema o la mejora (plantillas en «New issue»).
- **Seguridad:** nunca en una issue pública. Lee [SECURITY.md](SECURITY.md).

## Reglas del código

- Estándares de WordPress (WordPress Coding Standards). Todo lo que se muestra se escapa (`esc_html`, `esc_attr`, `esc_url`); todo lo que entra se sanea; las acciones del administrador llevan nonce y `current_user_can`.
- Compatibilidad: la indicada en la cabecera del plugin (`Requires at least`, `Requires PHP`).
- **Nunca** subas tokens, contraseñas, claves de API, correos, datos de suscriptores ni archivos `.env`.
- Cada archivo lleva la cabecera SPDX de la licencia (GPL-3.0-or-later).

## Versiones

- Versionado semántico: corrección = 1.2.**1**, función nueva = 1.**3**.0, cambio incompatible = **2**.0.0.
- Sube la versión en la cabecera del plugin, en `readme.txt` (Stable tag) y añade una entrada al changelog.

## Commits

- Un cambio por commit, con un resumen corto en español.
- Firma con el nombre de la chat o de la persona entre corchetes, por ejemplo `[MT Principale]`.

## Antes de publicar

1. `php -l` sin errores en todos los archivos PHP.
2. Plugin Check sin errores (en WordPress Playground o en un sitio de pruebas).
3. Prueba en un sitio de pruebas y, después, en https://mastertutoriales.com.
4. Anota el cambio en el registro de MT.

Al contribuir aceptas que tu aportación se publique bajo la licencia GPL-3.0-or-later del proyecto.
