# Política de seguridad

## Versiones con soporte

Solo la **última versión** de MT Feed Socios recibe correcciones de seguridad. Antes de informar de un problema, comprueba que ocurre en la versión más reciente.

## Cómo informar de una vulnerabilidad

**No abras una issue pública** ni publiques detalles del fallo antes de que esté corregido.

1. Usa el botón **Report a vulnerability** de la pestaña **Security** de este repositorio: el informe es privado y solo lo vemos nosotros.
2. O sigue las instrucciones de nuestro archivo security.txt: https://mastertutoriales.com/.well-known/security.txt
3. Si no puedes, escríbenos desde la página de contacto: https://mastertutoriales.com/contacto/ (el asunto puede ser solo «Seguridad: MT Feed Socios»).

Incluye, si puedes:

- versión del plugin, de WordPress y de PHP;
- qué ocurre y qué debería ocurrir;
- pasos para reproducirlo o una prueba de concepto mínima;
- el impacto que crees que tiene.

## Qué puedes esperar

- Confirmación de recepción en un plazo de **7 días**.
- Una primera valoración en un plazo de **14 días**.
- Si el fallo se confirma, publicaremos una versión corregida lo antes posible y, si quieres, te mencionaremos en el changelog.

## Verificar las versiones

Las versiones publicadas en [Releases](https://github.com/MasterTutoriales/mt-feed-socios/releases) van firmadas con la clave PGP **MasterTutoriales Releases**:

- Clave pública: [KEYS.asc](KEYS.asc)
- Huella: `1CDD 5512 3BB2 AF6F DF5D  EF40 984A FB5D 5915 8993`
- Firmada por la clave de Proton Mail de nuestro contacto de seguridad (huella `18A5 D207 B567 3C8A D62A  1C71 4AB6 6E03 4FF2 A653`).

Las instrucciones están en el [README](README.md#verificar-las-descargas). Si encuentras un archivo que dice ser de MasterTutoriales sin una firma válida de esta clave, no lo instales e infórmanos como se indica arriba.

## Fuera de alcance

- Problemas de WordPress, de otros plugins o del alojamiento (infórmalos a sus autores).
- Ataques que necesitan una cuenta de administrador o acceso al servidor.
- Ingeniería social, spam o pruebas de denegación de servicio contra https://mastertutoriales.com.

Haz pruebas solo en una instalación propia, nunca contra el sitio en producción.
