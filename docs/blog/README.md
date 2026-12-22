# Blog de Famedic

Módulo de blog con área pública (`/blog`) y administración (`/admin/blog`).

## Rutas

| Superficie | URL | Nombre de ruta |
| --- | --- | --- |
| Listado | `/blog` (`?page=N`) | `blog.index` |
| Categoría | `/blog/categoria/{slug}` | `blog.category` |
| Perfil de autor | `/blog/autor/{slug}` | `blog.author` |
| Artículo | `/blog/{slug}` | `blog.show` |
| Sitemap | `/sitemap.xml` | `sitemap` |
| Admin: artículos | `/admin/blog/articles` | `admin.blog.articles.*` |
| Admin: vista previa | `/admin/blog/articles/{id}/preview` | `admin.blog.articles.preview` |
| Admin: categorías | `/admin/blog/categories` | `admin.blog.categories.*` |
| Admin: escritores | `/admin/blog/authors` | `admin.blog.authors.*` |
| Admin: mi perfil público | `/admin/blog/profile` | `admin.blog.profile` |

## Permisos y rol "Escritor"

Se reutiliza el sistema existente (Spatie Permission sobre `Administrator`):

| Permiso | Para qué |
| --- | --- |
| `blog.manage` | Entrar al blog, crear/editar/previsualizar/publicar/retirar **sus** artículos y editar **su** perfil público. |
| `blog.manage.categories` | Crear y editar categorías. |
| `blog.manage.all` | Gestionar todos los artículos, asignar autores, gestionar perfiles y eliminar categorías. |

- Rol **Escritor** = `blog.manage` + `blog.manage.categories` (lo crea la migración `2026_12_07_100100_add_blog_permissions_and_writer_role`).
- Rol **Administrador** recibe además `blog.manage.all`.
- Las políticas (`BlogArticlePolicy`, `BlogCategoryPolicy`, `BlogAuthorProfilePolicy`, `BlogMediaPolicy`) autorizan en el servidor cada operación, incluidas la vista previa, publicar/retirar, la firma de cargas y la confirmación de medios.
- Una cuenta cuyos permisos son sólo `blog.*` (p. ej. sólo Escritor) queda restringida a `/admin/blog/*` en `EnsureUserHasAdminAccount`; el menú sólo muestra "Blog".

### Asignar el rol Escritor

1. Admin → **Personal y permisos → Administradores**.
2. Crear o editar al administrador y marcar el rol **Escritor**.
3. La primera vez que entra al blog se crea su perfil público (nombre + apellido paterno; sin correo ni teléfono). Él puede editarlo en **Blog → Mi perfil público**; el administrador puede desactivarlo, cambiar su slug o vincularlo a otra cuenta en **Blog → Escritores**.

La cuenta que actúa en el admin está separada del perfil público (`blog_author_profiles`). Para un Escritor, el autor de su artículo siempre es su propio perfil (se decide en el servidor). El administrador puede elegir cualquier perfil.

## Estados, URLs y visibilidad

- Estados: `draft` y `published`. "Retirar del sitio" vuelve el artículo a borrador.
- Criterio único de visibilidad: `BlogArticle::scopePubliclyVisible()` (`status = published` y `published_at <= now()`). Lo usan listado, categoría, autor, detalle, relacionados, sitemap y la visibilidad de medios.
- Un borrador incompleto se puede guardar. Al publicar (o al guardar un artículo ya publicado) se exigen título, slug definitivo, resumen, autor, categoría, contenido completo y alt de imágenes/portada.
- Slug: se genera del título al crear y es editable. Cambiar el título no cambia la URL.
- Al cambiar el slug de un artículo publicado o de una categoría activa se registra una redirección 301 (`blog_slug_redirects`): sin cadenas (todas apuntan al slug vigente), con verificación de colisiones y reutilizando el slug si se vuelve a uno anterior. Si el destino no es visible (p. ej. retirado), la URL anterior responde 404 sin revelar contenido.
- Categorías y perfiles con artículos no se pueden eliminar sin reasignar; se pueden desactivar. Un artículo de una categoría inactiva sigue publicado, sin enlace a la categoría.

## Editor de bloques

Editor propio en React (`resources/js/Pages/Admin/Blog/Components/BlockEditor.jsx`) sin dependencias nuevas. El texto con formato reutiliza **MDXEditor** (ya en `package.json`).

Bloques: `paragraph`, `heading` (H2–H4), `list`, `quote`, `image` (alt + pie), `video`, `audio`, `embed` (YouTube/Spotify), `social` (Instagram/Facebook/TikTok) y `cta`. Se pueden insertar, eliminar, editar y reordenar con botones accesibles por teclado; el orden se conserva al guardar y reabrir.

En el servidor (`BlogContentValidator`): estructura validada, tipos permitidos, máx. 200 bloques, ids estables; Markdown → HTML con CommonMark (`html_input: strip`, `allow_unsafe_links: false`) y luego un sanitizador con lista blanca (`BlogRichText`). Los enlaces sólo pueden ser `http(s)`, `mailto`, `tel` o rutas relativas.

### CTA

Cada CTA tiene etiqueta, texto opcional y un destino interno estructurado que el servidor valida y resuelve a la ruta real (`BlogCtaDestinations`):

- `laboratory_test` → `laboratory-tests.test`
- `laboratory_category` → `laboratory-tests` con marca y categoría
- `laboratory_brand` → `laboratory-tests` de una marca
- `membership` → `medical-attention`
- `landing` → `/c/{slug}` de una landing activa de campañas (conserva la atribución existente)
- `path` → sólo rutas públicas permitidas

Si el destino deja de existir, el CTA no se muestra. El botón navega al destino; la compra sigue el flujo normal. No se agregan eventos de tracking nuevos: el sitio no tiene tracking genérico de clics internos y las landings ya registran su visita/atribución en `/c/{slug}`.

### Embeds

- YouTube y Spotify: lista explícita de proveedores con URLs normalizadas (`youtube-nocookie.com/embed/{id}`, `open.spotify.com/embed/...`). YouTube se carga al hacer clic (fachada con miniatura); Spotify, al acercarse a la vista. Sin reproducción automática.
- Instagram, Facebook y TikTok: tarjeta con enlace siempre; si la URL admite embed se carga sólo al pulsar "Mostrar publicación". Si no (enlaces cortos, publicaciones privadas o `BLOG_SOCIAL_EMBEDS_ENABLED=false`), queda la tarjeta.

## Medios (Cloudinary)

Integración propia sobre el cliente HTTP de Laravel (`app/Services/Blog/Cloudinary/CloudinaryClient.php`), sin SDK nuevo.

Flujo:

1. **Firma** (`POST /admin/blog/media/sign`): el servidor valida tipo, extensión, MIME y tamaño, crea `blog_media` en estado `pending` y firma parámetros de alcance limitado: un `public_id` concreto dentro de `BLOG_CLOUDINARY_FOLDER/{entorno}/Y/m/uuid`, `type=authenticated`, `allowed_formats` y `overwrite=false`.
2. **Carga**: el navegador sube directo a Cloudinary con progreso. Si falla, el resto del formulario se conserva.
3. **Confirmación** (`POST /admin/blog/media/{id}/confirm`): se verifica la firma de la respuesta (`sha1(public_id&version + secret)`) y se consulta la Admin API para obtener formato y bytes autoritativos. Si no cumplen, el archivo se destruye.
4. **Referencias**: al guardar, el servidor verifica que cada medio exista, esté confirmado, sea del tipo correcto y que el usuario pueda usarlo (lo subió él, ya estaba en el artículo o es administrador). Se mantiene la tabla `blog_article_media` con FK `restrict` (no se puede borrar un medio en uso).
5. **Visibilidad**: los medios se suben privados (`authenticated`). Pasan a públicos (`upload`, vía `rename` con `to_type`) sólo cuando los usa un artículo visible o un perfil activo, y vuelven a privados al retirarse. La vista previa usa URLs firmadas (`s--…--`). Si el cambio de tipo falla, el artículo publicado sigue mostrando URL firmada y se registra un warning.
6. **Limpieza**: `php artisan blog:prune-media [--dry-run]` (programado a diario a las 03:15) elimina cargas `pending` de más de 24 h y medios sin referencias de más de 7 días. Antes de borrar vuelve a comprobar referencias con bloqueo; nunca elimina un medio en uso. Sin credenciales sólo limpia registros `pending`.

### Variables de entorno (sin valores)

```
CLOUDINARY_CLOUD_NAME=
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=
BLOG_CLOUDINARY_FOLDER=famedic/blog
BLOG_MEDIA_IMAGE_MAX_BYTES=        # por defecto 10 MB
BLOG_MEDIA_VIDEO_MAX_BYTES=        # por defecto 200 MB
BLOG_MEDIA_AUDIO_MAX_BYTES=        # por defecto 50 MB
BLOG_SOCIAL_EMBEDS_ENABLED=true
```

El secreto sólo se lee en el servidor (`config/blog.php`); nunca se envía al navegador. Sin credenciales el editor muestra que la carga no está disponible y el resto del blog funciona.

### Configurar Cloudinary para desarrollo

1. Usar una cuenta o subcuenta de pruebas (no la de producción).
2. Definir las variables anteriores en `.env` y ejecutar `php artisan config:clear`.
3. Para entrega `authenticated`, activar en Cloudinary → Settings → Security las URLs firmadas ("Strict transformations" opcional).
4. Formatos permitidos: imagen `jpg/jpeg/png/webp/gif`; video `mp4/webm/mov`; audio `mp3/m4a/aac/wav/ogg/webm`.

## SEO

- Cada página pública envía `meta_title`, `description`, `canonical_url`, Open Graph/Twitter y JSON-LD (`BlogPosting` en artículos, `Blog` en el listado) como props; `app.blade.php` y `partials/meta-tags.blade.php` los imprimen en el HTML inicial.
- HTML inicial sin JavaScript: si el SSR de Inertia está activo se usa su HTML. Si no, `resources/views/blog/inertia-root.blade.php` imprime un HTML Blade acotado al blog (título, autor, fecha, bloques, CTA, enlaces) dentro de `#app`, y `app.jsx` monta React con `createRoot` en lugar de hidratar. No hay infraestructura nueva.
- Vista previa: `noindex, nofollow`, `X-Robots-Tag` y `Cache-Control: private, no-store`.
- `/sitemap.xml` sólo lista URLs canónicas públicas (inicio, catálogo, blog, categorías activas con artículos, autores activos con artículos y artículos visibles). Se recomienda añadir `Sitemap: https://famedic.com.mx/sitemap.xml` a `public/robots.txt`.

## Pruebas

```
bash scripts/run-isolated-pest.sh tests/Feature/Blog
```

Cloudinary se valida con dobles (`Http::fake` y credenciales ficticias en `tests/Feature/Blog/helpers.php`). Pendiente contra el proveedor real: carga directa desde el navegador (CORS y firma), la respuesta real de `rename` con `to_type` sobre el mismo `public_id`, URLs firmadas de entrega `authenticated` con transformaciones y `destroy`.
