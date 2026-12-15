# Gestion tienda - tpvfox

## Introduccion

Mas informacion en https://ayuda.svigo.es/index.php/portafolios/83-tpvfox-gestion-de-empresa/247-presentacion-y-instalacion-de-tpvfox

## Actualizar una instalacion

Desde la carpeta de la instalacion (una por ejercicio), en su rama:

```bash
git pull && for d in modulos/*/; do [ -f "${d}parametros.xml" ] && mkdir -p "${d}cache" && chown www-data:www-data "${d}cache"; done; git log --oneline -1
```

La carpeta `cache/` de cada modulo no esta en git: en ella guarda el servidor web la configuracion del modulo
(`parametros.xml`). Si el `git pull` se hace como root, la carpeta de un modulo nuevo queda de root y el servidor web
no puede crear su `cache/`. La linea la crea con dueno `www-data`; si ya existen, no hace nada.
