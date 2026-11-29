# MT Feed Socios

Plugin de WordPress de [MasterTutoriales](https://mastertutoriales.com). Versión **1.2.1**.

Feed RSS privado con el texto completo para agregadores autorizados. Cada socio tiene su propio token; sin un token válido el feed responde 404. El feed público sigue mostrando solo el extracto.

Ajustes: **Ajustes › MT Feed Socios**.

## Revisión de seguridad

El código ha pasado las revisiones de seguridad y calidad (noviembre de 2026) sin problemas detectados:

- [Plugin Check](https://wordpress.org/plugins/plugin-check/), la herramienta oficial del equipo de plugins de WordPress.org.
- [JAZ-X Code Inspection](https://wordpress.org/plugins/jaz-x-code-inspection/), inspección estática del código.
- [Semgrep](https://semgrep.dev/), análisis estático de seguridad: 0 problemas.

Si encuentras un problema de seguridad, lee [SECURITY.md](SECURITY.md).

## Instalar o actualizar

1. Descarga el repositorio (**Code › Download ZIP**), descomprímelo y vuelve a comprimir solo los archivos del plugin dentro de una carpeta `mt-feed-socios/`.
2. WordPress › Plugins › Añadir plugin › Subir plugin › elegir el .zip › **«Reemplazar el actual por el subido»**.
3. Comprueba el sitio y anota el cambio en el registro de MT.

## Reglas del repositorio

- Repositorio **público**: cualquiera puede leer el código; solo el equipo de MasterTutoriales publica cambios.
- Nunca subir tokens, contraseñas, claves de API, correos, datos de suscriptores ni archivos `.env`.
- Cómo contribuir: [CONTRIBUTING.md](CONTRIBUTING.md).

## Licencia

MT Feed Socios
Copyright (C) 2026 Angel I. Matos Rivas — https://mastertutoriales.com

Este plugin es software libre: puedes redistribuirlo y/o modificarlo
bajo los términos de la Licencia Pública General GNU (GPL) publicada
por la Free Software Foundation, ya sea la versión 3 de la Licencia
o (a tu elección) cualquier versión posterior.

Se distribuye SIN NINGUNA GARANTÍA. Consulta el archivo
[LICENSE](LICENSE) para ver el texto completo.
