-- =====================================================================
--  PROCEDIMIENTOS ALMACENADOS DE LA TIENDA
--  Se instalan solos al abrir la tienda (models/Preparacion.php → actualizar()).
--  También puedes importarlo a mano en phpMyAdmin (pestaña SQL o Importar):
--  usa DELIMITER, igual que la consola de MySQL.
--
--  Convenciones
--   · Nombre: sp_<módulo>_<acción>.
--   · Todos los parámetros llegan desde PHP con consultas preparadas (CALL sp(?, ?…)):
--     nunca se concatena texto del usuario, así que no hay inyección SQL.
--   · Los procedimientos que devuelven datos lo hacen con un SELECT final.
--   · Solo sp_pedido_cambiar_estado abre su propia transacción. Los demás pueden
--     usarse dentro de una transacción de PHP (p. ej. al crear un pedido).
--
--  Módulos: 1 Usuarios · 2 Bitácora · 3 Pedidos · 4 Cupones · 5 Catálogo
--           (productos, tallas, categorías, banners, favoritos, ajustes) · 6 Panel
--
--  Qué se quedó en PHP y por qué: las búsquedas con filtros variables (catálogo de la
--  tienda, lista de productos del panel y líneas del carrito) arman su WHERE y su ORDER BY
--  según los filtros y comparten la fórmula del precio vigente (Producto::SQL_PRECIO_FINAL).
--  Pasarlas a procedimientos obligaría a duplicar esa fórmula en varios sitios.
-- =====================================================================

DELIMITER $$

-- =====================================================================
-- 1. USUARIOS
-- =====================================================================

-- Datos visibles de un usuario (sin contraseña). tiene_clave = 0 si la cuenta se creó con Google.
-- p_id: id del usuario.
DROP PROCEDURE IF EXISTS sp_usuario_publico $$
CREATE PROCEDURE sp_usuario_publico(IN p_id INT UNSIGNED)
BEGIN
    SELECT id, nombre, email, telefono, rol, google_id, (password_hash <> '') AS tiene_clave
    FROM usuarios WHERE id = p_id;
END $$

-- Datos para validar el inicio de sesión. p_email: correo en minúsculas.
DROP PROCEDURE IF EXISTS sp_usuario_credenciales $$
CREATE PROCEDURE sp_usuario_credenciales(IN p_email VARCHAR(160))
BEGIN
    SELECT id, nombre, email, password_hash, rol FROM usuarios WHERE email = p_email;
END $$

-- Hash de la contraseña (para confirmar la contraseña actual). p_id: id del usuario.
DROP PROCEDURE IF EXISTS sp_usuario_hash $$
CREATE PROCEDURE sp_usuario_hash(IN p_id INT UNSIGNED)
BEGIN
    SELECT password_hash FROM usuarios WHERE id = p_id;
END $$

-- ¿El correo ya lo usa otra cuenta? p_email: correo · p_ignorar_id: id propio (0 si es nueva).
DROP PROCEDURE IF EXISTS sp_usuario_email_en_uso $$
CREATE PROCEDURE sp_usuario_email_en_uso(IN p_email VARCHAR(160), IN p_ignorar_id INT UNSIGNED)
BEGIN
    SELECT COUNT(*) AS total FROM usuarios WHERE email = p_email AND id <> p_ignorar_id;
END $$

-- Alta de cuenta con contraseña. p_hash: password_hash() calculado en PHP · p_rol: 'cliente' o 'admin'.
-- Devuelve: id.
DROP PROCEDURE IF EXISTS sp_usuario_crear $$
CREATE PROCEDURE sp_usuario_crear(IN p_nombre VARCHAR(120), IN p_email VARCHAR(160), IN p_hash VARCHAR(255),
                                  IN p_telefono VARCHAR(30), IN p_rol VARCHAR(10))
BEGIN
    INSERT INTO usuarios (nombre, email, password_hash, telefono, rol) VALUES (p_nombre, p_email, p_hash, p_telefono, p_rol);
    SELECT LAST_INSERT_ID() AS id;
END $$

-- Cambia nombre, correo y teléfono (Mi perfil).
DROP PROCEDURE IF EXISTS sp_usuario_actualizar_datos $$
CREATE PROCEDURE sp_usuario_actualizar_datos(IN p_id INT UNSIGNED, IN p_nombre VARCHAR(120), IN p_email VARCHAR(160), IN p_telefono VARCHAR(30))
BEGIN
    UPDATE usuarios SET nombre = p_nombre, email = p_email, telefono = p_telefono WHERE id = p_id;
END $$

-- Guarda una contraseña nueva. p_hash: password_hash() calculado en PHP.
DROP PROCEDURE IF EXISTS sp_usuario_cambiar_clave $$
CREATE PROCEDURE sp_usuario_cambiar_clave(IN p_id INT UNSIGNED, IN p_hash VARCHAR(255))
BEGIN
    UPDATE usuarios SET password_hash = p_hash WHERE id = p_id;
END $$

-- Cuenta del dueño (Panel > Ajustes). p_hash NULL = conserva la contraseña actual.
DROP PROCEDURE IF EXISTS sp_usuario_actualizar_cuenta $$
CREATE PROCEDURE sp_usuario_actualizar_cuenta(IN p_id INT UNSIGNED, IN p_nombre VARCHAR(120), IN p_email VARCHAR(160), IN p_hash VARCHAR(255))
BEGIN
    UPDATE usuarios SET nombre = p_nombre, email = p_email, password_hash = COALESCE(p_hash, password_hash) WHERE id = p_id;
END $$

-- Busca la cuenta ya vinculada a Google. p_google_id: identificador "sub" del id_token.
DROP PROCEDURE IF EXISTS sp_usuario_por_google $$
CREATE PROCEDURE sp_usuario_por_google(IN p_google_id VARCHAR(64))
BEGIN
    SELECT id, nombre, email, rol FROM usuarios WHERE google_id = p_google_id;
END $$

-- Vincula Google a una cuenta existente con el mismo correo (así no se duplica el usuario).
DROP PROCEDURE IF EXISTS sp_usuario_vincular_google $$
CREATE PROCEDURE sp_usuario_vincular_google(IN p_id INT UNSIGNED, IN p_google_id VARCHAR(64))
BEGIN
    UPDATE usuarios SET google_id = p_google_id WHERE id = p_id AND (google_id IS NULL OR google_id = p_google_id);
END $$

-- Alta de un cliente que entra por primera vez con Google (sin contraseña propia).
-- Devuelve: id.
DROP PROCEDURE IF EXISTS sp_usuario_crear_google $$
CREATE PROCEDURE sp_usuario_crear_google(IN p_nombre VARCHAR(120), IN p_email VARCHAR(160), IN p_google_id VARCHAR(64))
BEGIN
    INSERT INTO usuarios (nombre, email, password_hash, rol, google_id) VALUES (p_nombre, p_email, '', 'cliente', p_google_id);
    SELECT LAST_INSERT_ID() AS id;
END $$

-- =====================================================================
-- 2. BITÁCORA (logs de actividad)
-- =====================================================================

-- Guarda un registro. p_usuario_id puede ser NULL (visitante o intento fallido);
-- p_usuario_nombre / p_usuario_email se copian para conservarlos aunque se borre la cuenta.
-- p_accion: clave corta (inicio_sesion, acceso_fallido, crear, modificar, eliminar…)
-- p_modulo: área del sistema (sesion, productos, pedidos…) · p_referencia: id del registro afectado.
DROP PROCEDURE IF EXISTS sp_bitacora_registrar $$
CREATE PROCEDURE sp_bitacora_registrar(IN p_usuario_id INT UNSIGNED, IN p_usuario_nombre VARCHAR(120), IN p_usuario_email VARCHAR(160),
                                       IN p_accion VARCHAR(40), IN p_modulo VARCHAR(40), IN p_referencia VARCHAR(60),
                                       IN p_descripcion VARCHAR(500), IN p_ip VARCHAR(45), IN p_agente VARCHAR(255))
BEGIN
    INSERT INTO bitacora (usuario_id, usuario_nombre, usuario_email, accion, modulo, referencia, descripcion, ip, agente)
    VALUES (p_usuario_id, p_usuario_nombre, p_usuario_email, p_accion, p_modulo, p_referencia, p_descripcion, p_ip, p_agente);
END $$

-- Filtros comunes de la bitácora (NULL = sin filtro):
--   p_desde / p_hasta: fechas (inclusive) · p_accion · p_modulo
--   p_usuario_like: patrón LIKE ya escapado para nombre o correo · p_texto_like: patrón LIKE para la descripción
DROP PROCEDURE IF EXISTS sp_bitacora_contar $$
CREATE PROCEDURE sp_bitacora_contar(IN p_desde DATE, IN p_hasta DATE, IN p_accion VARCHAR(40), IN p_modulo VARCHAR(40),
                                    IN p_usuario_like VARCHAR(170), IN p_texto_like VARCHAR(170))
BEGIN
    SELECT COUNT(*) AS total FROM bitacora
    WHERE (p_desde IS NULL OR creado_en >= p_desde)
      AND (p_hasta IS NULL OR creado_en < DATE_ADD(p_hasta, INTERVAL 1 DAY))
      AND (p_accion IS NULL OR accion = p_accion)
      AND (p_modulo IS NULL OR modulo = p_modulo)
      AND (p_usuario_like IS NULL OR usuario_nombre LIKE p_usuario_like OR usuario_email LIKE p_usuario_like)
      AND (p_texto_like IS NULL OR descripcion LIKE p_texto_like);
END $$

-- Página de la bitácora, de lo más reciente a lo más antiguo. Mismos filtros + p_limite / p_desde_fila.
DROP PROCEDURE IF EXISTS sp_bitacora_listar $$
CREATE PROCEDURE sp_bitacora_listar(IN p_desde DATE, IN p_hasta DATE, IN p_accion VARCHAR(40), IN p_modulo VARCHAR(40),
                                    IN p_usuario_like VARCHAR(170), IN p_texto_like VARCHAR(170),
                                    IN p_limite INT, IN p_desde_fila INT)
BEGIN
    SELECT id, usuario_id, usuario_nombre, usuario_email, accion, modulo, referencia, descripcion, ip, agente, creado_en
    FROM bitacora
    WHERE (p_desde IS NULL OR creado_en >= p_desde)
      AND (p_hasta IS NULL OR creado_en < DATE_ADD(p_hasta, INTERVAL 1 DAY))
      AND (p_accion IS NULL OR accion = p_accion)
      AND (p_modulo IS NULL OR modulo = p_modulo)
      AND (p_usuario_like IS NULL OR usuario_nombre LIKE p_usuario_like OR usuario_email LIKE p_usuario_like)
      AND (p_texto_like IS NULL OR descripcion LIKE p_texto_like)
    ORDER BY creado_en DESC, id DESC
    LIMIT p_limite OFFSET p_desde_fila;
END $$

-- Acciones registradas sobre un registro concreto (p. ej. el historial de un pedido),
-- de la más antigua a la más reciente. p_modulo: pedidos · p_referencia: código del pedido.
DROP PROCEDURE IF EXISTS sp_bitacora_por_referencia $$
CREATE PROCEDURE sp_bitacora_por_referencia(IN p_modulo VARCHAR(40), IN p_referencia VARCHAR(60))
BEGIN
    SELECT id, usuario_id, usuario_nombre, usuario_email, accion, modulo, referencia, descripcion, creado_en
    FROM bitacora WHERE modulo = p_modulo AND referencia = p_referencia
    ORDER BY creado_en, id;
END $$

-- =====================================================================
-- 3. PEDIDOS
-- =====================================================================

-- Pedido por su código (página de gracias). p_codigo: código tipo P251117-AB12.
DROP PROCEDURE IF EXISTS sp_pedido_por_codigo $$
CREATE PROCEDURE sp_pedido_por_codigo(IN p_codigo VARCHAR(24))
BEGIN
    SELECT * FROM pedidos WHERE codigo = p_codigo;
END $$

-- Pedido por id (panel).
DROP PROCEDURE IF EXISTS sp_pedido_por_id $$
CREATE PROCEDURE sp_pedido_por_id(IN p_id INT UNSIGNED)
BEGIN
    SELECT * FROM pedidos WHERE id = p_id;
END $$

-- Prendas de un pedido.
DROP PROCEDURE IF EXISTS sp_pedido_items $$
CREATE PROCEDURE sp_pedido_items(IN p_pedido_id INT UNSIGNED)
BEGIN
    SELECT * FROM pedido_items WHERE pedido_id = p_pedido_id ORDER BY id;
END $$

-- Historial de un cliente (Mis pedidos), del más reciente al más antiguo.
DROP PROCEDURE IF EXISTS sp_pedidos_del_usuario $$
CREATE PROCEDURE sp_pedidos_del_usuario(IN p_usuario_id INT UNSIGNED)
BEGIN
    SELECT * FROM pedidos WHERE usuario_id = p_usuario_id ORDER BY creado_en DESC, id DESC;
END $$

-- Número de pedidos de un cliente (Mi perfil).
DROP PROCEDURE IF EXISTS sp_pedido_contar_del_usuario $$
CREATE PROCEDURE sp_pedido_contar_del_usuario(IN p_usuario_id INT UNSIGNED)
BEGIN
    SELECT COUNT(*) AS total FROM pedidos WHERE usuario_id = p_usuario_id;
END $$

-- Pedidos pendientes de confirmar (aviso del panel).
DROP PROCEDURE IF EXISTS sp_pedido_contar_pendientes $$
CREATE PROCEDURE sp_pedido_contar_pendientes()
BEGIN
    SELECT COUNT(*) AS total FROM pedidos WHERE estado = 'pendiente';
END $$

-- Cuántos pedidos hay en cada estado (filtro del panel).
DROP PROCEDURE IF EXISTS sp_pedido_conteos_por_estado $$
CREATE PROCEDURE sp_pedido_conteos_por_estado()
BEGIN
    SELECT estado, COUNT(*) AS n FROM pedidos GROUP BY estado;
END $$

-- Total de pedidos con filtro. p_estado NULL = todos · p_like: patrón LIKE ya escapado (NULL = sin búsqueda)
-- que se busca en código, nombre, correo y teléfono.
DROP PROCEDURE IF EXISTS sp_pedido_contar $$
CREATE PROCEDURE sp_pedido_contar(IN p_estado VARCHAR(20), IN p_like VARCHAR(170))
BEGIN
    SELECT COUNT(*) AS total FROM pedidos
    WHERE (p_estado IS NULL OR estado = p_estado)
      AND (p_like IS NULL OR codigo LIKE p_like OR nombre LIKE p_like OR email LIKE p_like OR telefono LIKE p_like);
END $$

-- Página de pedidos con el mismo filtro. p_limite / p_desde_fila: paginación.
DROP PROCEDURE IF EXISTS sp_pedido_listar $$
CREATE PROCEDURE sp_pedido_listar(IN p_estado VARCHAR(20), IN p_like VARCHAR(170), IN p_limite INT, IN p_desde_fila INT)
BEGIN
    SELECT * FROM pedidos
    WHERE (p_estado IS NULL OR estado = p_estado)
      AND (p_like IS NULL OR codigo LIKE p_like OR nombre LIKE p_like OR email LIKE p_like OR telefono LIKE p_like)
    ORDER BY creado_en DESC, id DESC
    LIMIT p_limite OFFSET p_desde_fila;
END $$

-- Bloquea la talla de una prenda y devuelve su stock (dentro de la transacción de compra).
DROP PROCEDURE IF EXISTS sp_stock_bloquear $$
CREATE PROCEDURE sp_stock_bloquear(IN p_producto_id INT UNSIGNED, IN p_talla VARCHAR(10))
BEGIN
    SELECT stock FROM producto_tallas WHERE producto_id = p_producto_id AND talla = p_talla FOR UPDATE;
END $$

-- ¿Ya existe ese código de pedido? (se genera al azar en PHP).
DROP PROCEDURE IF EXISTS sp_pedido_codigo_existe $$
CREATE PROCEDURE sp_pedido_codigo_existe(IN p_codigo VARCHAR(24))
BEGIN
    SELECT COUNT(*) AS total FROM pedidos WHERE codigo = p_codigo;
END $$

-- Guarda el encabezado del pedido. Los importes ya vienen validados y calculados en PHP.
-- p_recompra_de: id del pedido anterior si la compra salió de "Volver a comprar" (NULL si no).
-- Devuelve: id.
DROP PROCEDURE IF EXISTS sp_pedido_insertar $$
CREATE PROCEDURE sp_pedido_insertar(IN p_codigo VARCHAR(24), IN p_usuario_id INT UNSIGNED, IN p_nombre VARCHAR(120), IN p_email VARCHAR(160),
                                    IN p_telefono VARCHAR(30), IN p_direccion VARCHAR(255), IN p_ciudad VARCHAR(80), IN p_cp VARCHAR(12),
                                    IN p_notas VARCHAR(500), IN p_metodo VARCHAR(20), IN p_subtotal DECIMAL(10,2), IN p_descuento DECIMAL(10,2),
                                    IN p_envio DECIMAL(10,2), IN p_total DECIMAL(10,2), IN p_cupon VARCHAR(30), IN p_recompra_de INT UNSIGNED)
BEGIN
    INSERT INTO pedidos (codigo, usuario_id, nombre, email, telefono, direccion, ciudad, cp, notas, metodo_pago, subtotal, descuento, envio, total, cupon_codigo, recompra_de)
    VALUES (p_codigo, p_usuario_id, p_nombre, p_email, p_telefono, p_direccion, p_ciudad, p_cp, p_notas, p_metodo, p_subtotal, p_descuento, p_envio, p_total, p_cupon, p_recompra_de);
    SELECT LAST_INSERT_ID() AS id;
END $$

-- Agrega una prenda al pedido y descuenta su stock en el mismo paso.
DROP PROCEDURE IF EXISTS sp_pedido_agregar_item $$
CREATE PROCEDURE sp_pedido_agregar_item(IN p_pedido_id INT UNSIGNED, IN p_producto_id INT UNSIGNED, IN p_nombre VARCHAR(160),
                                        IN p_talla VARCHAR(10), IN p_precio DECIMAL(10,2), IN p_cantidad INT)
BEGIN
    INSERT INTO pedido_items (pedido_id, producto_id, nombre, talla, precio, cantidad)
    VALUES (p_pedido_id, p_producto_id, p_nombre, p_talla, p_precio, p_cantidad);
    UPDATE producto_tallas SET stock = stock - p_cantidad WHERE producto_id = p_producto_id AND talla = p_talla;
END $$

-- Devuelve al inventario las piezas de un pedido y libera el uso de su cupón.
-- No abre transacción: la usan sp_pedido_cambiar_estado y sp_pedido_cancelar_cliente dentro de la suya.
DROP PROCEDURE IF EXISTS sp_pedido_reponer $$
CREATE PROCEDURE sp_pedido_reponer(IN p_id INT UNSIGNED)
BEGIN
    DECLARE v_cupon VARCHAR(30);
    SELECT cupon_codigo INTO v_cupon FROM pedidos WHERE id = p_id;
    UPDATE producto_tallas t
    JOIN (SELECT producto_id, talla, SUM(cantidad) AS cantidad FROM pedido_items
          WHERE pedido_id = p_id AND producto_id IS NOT NULL GROUP BY producto_id, talla) i
      ON i.producto_id = t.producto_id AND i.talla = t.talla
    SET t.stock = t.stock + i.cantidad;
    IF v_cupon IS NOT NULL THEN
        UPDATE cupones SET usos = GREATEST(usos - 1, 0) WHERE codigo = v_cupon;
    END IF;
END $$

-- El DUEÑO cambia el estado de un pedido en una sola transacción. Al cancelar devuelve las piezas
-- al inventario, libera el cupón y guarda cuándo y quién canceló. Un pedido cancelado ya no se
-- puede cambiar (error 45000 "pedido_cancelado").
-- p_estado: pendiente | confirmado | enviado | entregado | cancelado · p_usuario_id: quien hace el cambio.
DROP PROCEDURE IF EXISTS sp_pedido_cambiar_estado $$
CREATE PROCEDURE sp_pedido_cambiar_estado(IN p_id INT UNSIGNED, IN p_estado VARCHAR(20), IN p_usuario_id INT UNSIGNED)
BEGIN
    DECLARE v_actual VARCHAR(20);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT estado INTO v_actual FROM pedidos WHERE id = p_id FOR UPDATE;
    IF v_actual IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'pedido_inexistente';
    END IF;
    IF v_actual = 'cancelado' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'pedido_cancelado';
    END IF;
    IF p_estado = 'cancelado' THEN
        CALL sp_pedido_reponer(p_id);
        UPDATE pedidos SET estado = 'cancelado', cancelado_en = NOW(), cancelado_por = p_usuario_id WHERE id = p_id;
    ELSE
        UPDATE pedidos SET estado = p_estado WHERE id = p_id;
    END IF;
    COMMIT;
END $$

-- El CLIENTE cancela su propio pedido. Todo se comprueba aquí, con la fila bloqueada, para que
-- dos clics o dos pestañas no cancelen dos veces. Errores 45000:
--   pedido_inexistente · pedido_ajeno (no es suyo) · pedido_cancelado (ya estaba cancelado)
--   pedido_no_cancelable (ya se envió o entregó).
-- p_id: pedido · p_usuario_id: cliente en sesión. Solo se cancela en estado pendiente o confirmado.
DROP PROCEDURE IF EXISTS sp_pedido_cancelar_cliente $$
CREATE PROCEDURE sp_pedido_cancelar_cliente(IN p_id INT UNSIGNED, IN p_usuario_id INT UNSIGNED)
BEGIN
    DECLARE v_estado VARCHAR(20);
    DECLARE v_dueno INT UNSIGNED;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT estado, usuario_id INTO v_estado, v_dueno FROM pedidos WHERE id = p_id FOR UPDATE;
    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'pedido_inexistente';
    END IF;
    IF v_dueno IS NULL OR v_dueno <> p_usuario_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'pedido_ajeno';
    END IF;
    IF v_estado = 'cancelado' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'pedido_cancelado';
    END IF;
    IF v_estado NOT IN ('pendiente', 'confirmado') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'pedido_no_cancelable';
    END IF;
    CALL sp_pedido_reponer(p_id);
    UPDATE pedidos SET estado = 'cancelado', cancelado_en = NOW(), cancelado_por = p_usuario_id WHERE id = p_id;
    COMMIT;
END $$

-- =====================================================================
-- 4. CUPONES
-- =====================================================================

-- Todos los cupones (panel): activos primero.
DROP PROCEDURE IF EXISTS sp_cupon_todos $$
CREATE PROCEDURE sp_cupon_todos()
BEGIN
    SELECT * FROM cupones ORDER BY activo DESC, id DESC;
END $$

DROP PROCEDURE IF EXISTS sp_cupon_por_id $$
CREATE PROCEDURE sp_cupon_por_id(IN p_id INT UNSIGNED)
BEGIN
    SELECT * FROM cupones WHERE id = p_id;
END $$

-- Cupón por el código que escribe el cliente (en mayúsculas).
DROP PROCEDURE IF EXISTS sp_cupon_por_codigo $$
CREATE PROCEDURE sp_cupon_por_codigo(IN p_codigo VARCHAR(30))
BEGIN
    SELECT * FROM cupones WHERE codigo = p_codigo;
END $$

-- ¿El código ya lo usa otro cupón? p_ignorar_id: id propio (0 si es nuevo).
DROP PROCEDURE IF EXISTS sp_cupon_codigo_existe $$
CREATE PROCEDURE sp_cupon_codigo_existe(IN p_codigo VARCHAR(30), IN p_ignorar_id INT UNSIGNED)
BEGIN
    SELECT COUNT(*) AS total FROM cupones WHERE codigo = p_codigo AND id <> p_ignorar_id;
END $$

-- Crea (p_id = 0) o actualiza un cupón. p_tipo: porcentaje | monto · p_usos_max / fechas: NULL = sin límite.
-- Devuelve: id.
DROP PROCEDURE IF EXISTS sp_cupon_guardar $$
CREATE PROCEDURE sp_cupon_guardar(IN p_id INT UNSIGNED, IN p_codigo VARCHAR(30), IN p_tipo VARCHAR(12), IN p_valor DECIMAL(10,2),
                                  IN p_minimo DECIMAL(10,2), IN p_usos_max INT, IN p_inicio DATE, IN p_fin DATE, IN p_activo TINYINT)
BEGIN
    IF p_id = 0 THEN
        INSERT INTO cupones (codigo, tipo, valor, minimo_compra, usos_max, inicio, fin, activo)
        VALUES (p_codigo, p_tipo, p_valor, p_minimo, p_usos_max, p_inicio, p_fin, p_activo);
        SELECT LAST_INSERT_ID() AS id;
    ELSE
        UPDATE cupones SET codigo = p_codigo, tipo = p_tipo, valor = p_valor, minimo_compra = p_minimo,
                           usos_max = p_usos_max, inicio = p_inicio, fin = p_fin, activo = p_activo
        WHERE id = p_id;
        SELECT p_id AS id;
    END IF;
END $$

DROP PROCEDURE IF EXISTS sp_cupon_eliminar $$
CREATE PROCEDURE sp_cupon_eliminar(IN p_id INT UNSIGNED)
BEGIN
    DELETE FROM cupones WHERE id = p_id;
END $$

-- Pausa o reactiva un cupón.
DROP PROCEDURE IF EXISTS sp_cupon_alternar $$
CREATE PROCEDURE sp_cupon_alternar(IN p_id INT UNSIGNED)
BEGIN
    UPDATE cupones SET activo = 1 - activo WHERE id = p_id;
END $$

-- Bloquea la fila del cupón (dentro de la transacción de compra) para contar bien sus usos.
DROP PROCEDURE IF EXISTS sp_cupon_bloquear $$
CREATE PROCEDURE sp_cupon_bloquear(IN p_codigo VARCHAR(30))
BEGIN
    SELECT id FROM cupones WHERE codigo = p_codigo FOR UPDATE;
END $$

-- Suma un uso al cupón (al crear un pedido).
DROP PROCEDURE IF EXISTS sp_cupon_sumar_uso $$
CREATE PROCEDURE sp_cupon_sumar_uso(IN p_codigo VARCHAR(30))
BEGIN
    UPDATE cupones SET usos = usos + 1 WHERE codigo = p_codigo;
END $$

-- =====================================================================
-- 5. CATÁLOGO: productos, tallas, categorías, banners, favoritos y ajustes
-- =====================================================================

-- Fila de la tabla productos tal cual (panel).
DROP PROCEDURE IF EXISTS sp_producto_cruda $$
CREATE PROCEDURE sp_producto_cruda(IN p_id INT UNSIGNED)
BEGIN
    SELECT * FROM productos WHERE id = p_id;
END $$

-- Tallas de una prenda con su stock, en orden de talla.
DROP PROCEDURE IF EXISTS sp_producto_tallas $$
CREATE PROCEDURE sp_producto_tallas(IN p_producto_id INT UNSIGNED)
BEGIN
    SELECT talla, stock FROM producto_tallas WHERE producto_id = p_producto_id
    ORDER BY FIELD(talla, 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'Única');
END $$

-- Stock de una talla si la prenda está visible (al agregar al carrito). Sin fila = no disponible.
DROP PROCEDURE IF EXISTS sp_producto_stock_talla $$
CREATE PROCEDURE sp_producto_stock_talla(IN p_producto_id INT UNSIGNED, IN p_talla VARCHAR(10))
BEGIN
    SELECT t.stock FROM producto_tallas t JOIN productos p ON p.id = t.producto_id
    WHERE p.id = p_producto_id AND p.activo = 1 AND t.talla = p_talla;
END $$

-- Crea (p_id = 0, con p_slug) o actualiza los datos de una prenda. Fechas y oferta: NULL = sin dato.
-- Devuelve: id.
DROP PROCEDURE IF EXISTS sp_producto_guardar $$
CREATE PROCEDURE sp_producto_guardar(IN p_id INT UNSIGNED, IN p_categoria_id INT UNSIGNED, IN p_nombre VARCHAR(160), IN p_slug VARCHAR(180),
                                     IN p_descripcion TEXT, IN p_precio DECIMAL(10,2), IN p_precio_oferta DECIMAL(10,2), IN p_oferta_hasta DATE,
                                     IN p_color_nombre VARCHAR(40), IN p_color_hex CHAR(7), IN p_imagen VARCHAR(255),
                                     IN p_activo TINYINT, IN p_destacado TINYINT)
BEGIN
    IF p_id = 0 THEN
        INSERT INTO productos (categoria_id, nombre, slug, descripcion, precio, precio_oferta, oferta_hasta, color_nombre, color_hex, imagen, activo, destacado)
        VALUES (p_categoria_id, p_nombre, p_slug, p_descripcion, p_precio, p_precio_oferta, p_oferta_hasta, p_color_nombre, p_color_hex, p_imagen, p_activo, p_destacado);
        SELECT LAST_INSERT_ID() AS id;
    ELSE
        UPDATE productos SET categoria_id = p_categoria_id, nombre = p_nombre, descripcion = p_descripcion, precio = p_precio,
                             precio_oferta = p_precio_oferta, oferta_hasta = p_oferta_hasta, color_nombre = p_color_nombre,
                             color_hex = p_color_hex, imagen = p_imagen, activo = p_activo, destacado = p_destacado
        WHERE id = p_id;
        SELECT p_id AS id;
    END IF;
END $$

-- Guarda el stock de una talla. p_stock NULL = la talla deja de ofrecerse (se borra).
DROP PROCEDURE IF EXISTS sp_producto_guardar_talla $$
CREATE PROCEDURE sp_producto_guardar_talla(IN p_producto_id INT UNSIGNED, IN p_talla VARCHAR(10), IN p_stock INT)
BEGIN
    IF p_stock IS NULL THEN
        DELETE FROM producto_tallas WHERE producto_id = p_producto_id AND talla = p_talla;
    ELSE
        INSERT INTO producto_tallas (producto_id, talla, stock) VALUES (p_producto_id, p_talla, p_stock)
        ON DUPLICATE KEY UPDATE stock = VALUES(stock);
    END IF;
END $$

-- Edición rápida desde la lista del panel (precio, oferta, visibilidad y destacado).
DROP PROCEDURE IF EXISTS sp_producto_guardar_rapido $$
CREATE PROCEDURE sp_producto_guardar_rapido(IN p_id INT UNSIGNED, IN p_precio DECIMAL(10,2), IN p_precio_oferta DECIMAL(10,2),
                                            IN p_oferta_hasta DATE, IN p_activo TINYINT, IN p_destacado TINYINT)
BEGIN
    UPDATE productos SET precio = p_precio, precio_oferta = p_precio_oferta, oferta_hasta = p_oferta_hasta,
                         activo = p_activo, destacado = p_destacado
    WHERE id = p_id;
END $$

-- Quita la oferta de una prenda.
DROP PROCEDURE IF EXISTS sp_producto_limpiar_oferta $$
CREATE PROCEDURE sp_producto_limpiar_oferta(IN p_id INT UNSIGNED)
BEGIN
    UPDATE productos SET precio_oferta = NULL, oferta_hasta = NULL WHERE id = p_id;
END $$

-- Borra una prenda (sus tallas y favoritos se borran en cascada; los pedidos conservan su historial).
DROP PROCEDURE IF EXISTS sp_producto_eliminar $$
CREATE PROCEDURE sp_producto_eliminar(IN p_id INT UNSIGNED)
BEGIN
    DELETE FROM productos WHERE id = p_id;
END $$

-- Categorías visibles con su número de prendas activas (tienda).
DROP PROCEDURE IF EXISTS sp_categorias_activas $$
CREATE PROCEDURE sp_categorias_activas()
BEGIN
    SELECT c.*, (SELECT COUNT(*) FROM productos p WHERE p.categoria_id = c.id AND p.activo = 1) AS total
    FROM categorias c WHERE c.activa = 1 ORDER BY c.orden, c.nombre;
END $$

-- Todas las categorías (también ocultas) con su total de prendas (panel).
DROP PROCEDURE IF EXISTS sp_categorias_con_total $$
CREATE PROCEDURE sp_categorias_con_total()
BEGIN
    SELECT c.*, (SELECT COUNT(*) FROM productos p WHERE p.categoria_id = c.id) AS total
    FROM categorias c ORDER BY c.orden, c.nombre;
END $$

-- Lista simple id/nombre para selects.
DROP PROCEDURE IF EXISTS sp_categorias_lista $$
CREATE PROCEDURE sp_categorias_lista()
BEGIN
    SELECT id, nombre FROM categorias ORDER BY orden, nombre;
END $$

-- Nombre y slug de las visibles (atajos de enlace en banners).
DROP PROCEDURE IF EXISTS sp_categorias_atajos $$
CREATE PROCEDURE sp_categorias_atajos()
BEGIN
    SELECT nombre, slug FROM categorias WHERE activa = 1 ORDER BY orden, nombre;
END $$

-- Una categoría (id, nombre, icono). Sin fila = no existe.
DROP PROCEDURE IF EXISTS sp_categoria_por_id $$
CREATE PROCEDURE sp_categoria_por_id(IN p_id INT UNSIGNED)
BEGIN
    SELECT id, nombre, icono FROM categorias WHERE id = p_id;
END $$

-- Alta de categoría (visible). p_slug: generado en PHP y único.
DROP PROCEDURE IF EXISTS sp_categoria_crear $$
CREATE PROCEDURE sp_categoria_crear(IN p_nombre VARCHAR(80), IN p_slug VARCHAR(100), IN p_icono VARCHAR(20), IN p_orden INT)
BEGIN
    INSERT INTO categorias (nombre, slug, icono, orden, activa) VALUES (p_nombre, p_slug, p_icono, p_orden, 1);
    SELECT LAST_INSERT_ID() AS id;
END $$

DROP PROCEDURE IF EXISTS sp_categoria_actualizar $$
CREATE PROCEDURE sp_categoria_actualizar(IN p_id INT UNSIGNED, IN p_nombre VARCHAR(80), IN p_icono VARCHAR(20), IN p_orden INT, IN p_activa TINYINT)
BEGIN
    UPDATE categorias SET nombre = p_nombre, icono = p_icono, orden = p_orden, activa = p_activa WHERE id = p_id;
END $$

-- Borra una categoría; sus prendas quedan "sin categoría" (ON DELETE SET NULL).
DROP PROCEDURE IF EXISTS sp_categoria_eliminar $$
CREATE PROCEDURE sp_categoria_eliminar(IN p_id INT UNSIGNED)
BEGIN
    DELETE FROM categorias WHERE id = p_id;
END $$

-- Banners que se ven hoy: activos y dentro de sus fechas.
DROP PROCEDURE IF EXISTS sp_banner_vigentes $$
CREATE PROCEDURE sp_banner_vigentes()
BEGIN
    SELECT * FROM banners
    WHERE activo = 1 AND (inicio IS NULL OR inicio <= CURDATE()) AND (fin IS NULL OR fin >= CURDATE())
    ORDER BY orden, id;
END $$

DROP PROCEDURE IF EXISTS sp_banner_todos $$
CREATE PROCEDURE sp_banner_todos()
BEGIN
    SELECT * FROM banners ORDER BY orden, id;
END $$

DROP PROCEDURE IF EXISTS sp_banner_por_id $$
CREATE PROCEDURE sp_banner_por_id(IN p_id INT UNSIGNED)
BEGIN
    SELECT * FROM banners WHERE id = p_id;
END $$

-- Crea (p_id = 0) o actualiza un banner. Textos opcionales y fechas: NULL. Devuelve: id.
DROP PROCEDURE IF EXISTS sp_banner_guardar $$
CREATE PROCEDURE sp_banner_guardar(IN p_id INT UNSIGNED, IN p_etiqueta VARCHAR(80), IN p_titulo VARCHAR(120), IN p_titulo_cursiva VARCHAR(120),
                                   IN p_texto VARCHAR(255), IN p_boton_texto VARCHAR(40), IN p_boton_enlace VARCHAR(255), IN p_color_fondo CHAR(7),
                                   IN p_imagen VARCHAR(255), IN p_activo TINYINT, IN p_orden INT, IN p_inicio DATE, IN p_fin DATE)
BEGIN
    IF p_id = 0 THEN
        INSERT INTO banners (etiqueta, titulo, titulo_cursiva, texto, boton_texto, boton_enlace, color_fondo, imagen, activo, orden, inicio, fin)
        VALUES (p_etiqueta, p_titulo, p_titulo_cursiva, p_texto, p_boton_texto, p_boton_enlace, p_color_fondo, p_imagen, p_activo, p_orden, p_inicio, p_fin);
        SELECT LAST_INSERT_ID() AS id;
    ELSE
        UPDATE banners SET etiqueta = p_etiqueta, titulo = p_titulo, titulo_cursiva = p_titulo_cursiva, texto = p_texto,
                           boton_texto = p_boton_texto, boton_enlace = p_boton_enlace, color_fondo = p_color_fondo, imagen = p_imagen,
                           activo = p_activo, orden = p_orden, inicio = p_inicio, fin = p_fin
        WHERE id = p_id;
        SELECT p_id AS id;
    END IF;
END $$

DROP PROCEDURE IF EXISTS sp_banner_eliminar $$
CREATE PROCEDURE sp_banner_eliminar(IN p_id INT UNSIGNED)
BEGIN
    DELETE FROM banners WHERE id = p_id;
END $$

-- Oculta o vuelve a mostrar un banner.
DROP PROCEDURE IF EXISTS sp_banner_alternar $$
CREATE PROCEDURE sp_banner_alternar(IN p_id INT UNSIGNED)
BEGIN
    UPDATE banners SET activo = 1 - activo WHERE id = p_id;
END $$

-- IDs de las prendas favoritas de un cliente.
DROP PROCEDURE IF EXISTS sp_favorito_ids $$
CREATE PROCEDURE sp_favorito_ids(IN p_usuario_id INT UNSIGNED)
BEGIN
    SELECT producto_id FROM favoritos WHERE usuario_id = p_usuario_id;
END $$

-- Guarda o quita una prenda de favoritos.
-- Devuelve: existe (0 si la prenda no existe) y favorito (1 si quedó guardada).
DROP PROCEDURE IF EXISTS sp_favorito_alternar $$
CREATE PROCEDURE sp_favorito_alternar(IN p_usuario_id INT UNSIGNED, IN p_producto_id INT UNSIGNED)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM productos WHERE id = p_producto_id) THEN
        SELECT 0 AS existe, 0 AS favorito;
    ELSEIF EXISTS (SELECT 1 FROM favoritos WHERE usuario_id = p_usuario_id AND producto_id = p_producto_id) THEN
        DELETE FROM favoritos WHERE usuario_id = p_usuario_id AND producto_id = p_producto_id;
        SELECT 1 AS existe, 0 AS favorito;
    ELSE
        INSERT INTO favoritos (usuario_id, producto_id) VALUES (p_usuario_id, p_producto_id);
        SELECT 1 AS existe, 1 AS favorito;
    END IF;
END $$

-- Todos los ajustes guardados (clave/valor).
DROP PROCEDURE IF EXISTS sp_ajustes_todos $$
CREATE PROCEDURE sp_ajustes_todos()
BEGIN
    SELECT clave, valor FROM ajustes;
END $$

-- Crea o actualiza un ajuste.
DROP PROCEDURE IF EXISTS sp_ajuste_guardar $$
CREATE PROCEDURE sp_ajuste_guardar(IN p_clave VARCHAR(60), IN p_valor TEXT)
BEGIN
    INSERT INTO ajustes (clave, valor) VALUES (p_clave, p_valor) ON DUPLICATE KEY UPDATE valor = VALUES(valor);
END $$

-- =====================================================================
-- 6. PANEL DEL DUEÑO (resumen y avisos)
-- =====================================================================

-- Cifras del panel en una sola llamada. p_inicio_mes: primer día del mes actual (fecha de PHP).
-- Devuelve: pendientes, ventas_mes, pedidos_mes, productos_activos, banners_vigentes, banners_por_vencer, sin_foto.
DROP PROCEDURE IF EXISTS sp_panel_cifras $$
CREATE PROCEDURE sp_panel_cifras(IN p_inicio_mes DATE)
BEGIN
    SELECT
        (SELECT COUNT(*) FROM pedidos WHERE estado = 'pendiente') AS pendientes,
        (SELECT COALESCE(SUM(total), 0) FROM pedidos WHERE estado <> 'cancelado' AND creado_en >= p_inicio_mes) AS ventas_mes,
        (SELECT COUNT(*) FROM pedidos WHERE estado <> 'cancelado' AND creado_en >= p_inicio_mes) AS pedidos_mes,
        (SELECT COUNT(*) FROM productos WHERE activo = 1) AS productos_activos,
        (SELECT COUNT(*) FROM banners WHERE activo = 1 AND (inicio IS NULL OR inicio <= CURDATE()) AND (fin IS NULL OR fin >= CURDATE())) AS banners_vigentes,
        (SELECT COUNT(*) FROM banners WHERE activo = 1 AND fin BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)) AS banners_por_vencer,
        (SELECT COUNT(*) FROM productos WHERE activo = 1 AND (imagen IS NULL OR imagen = '')) AS sin_foto;
END $$

-- Prendas visibles sin ninguna pieza en stock.
DROP PROCEDURE IF EXISTS sp_panel_agotados $$
CREATE PROCEDURE sp_panel_agotados(IN p_limite INT)
BEGIN
    SELECT p.id, p.nombre FROM productos p
    WHERE p.activo = 1 AND (SELECT COALESCE(SUM(t.stock), 0) FROM producto_tallas t WHERE t.producto_id = p.id) <= 0
    ORDER BY p.nombre LIMIT p_limite;
END $$

-- Prendas con alguna talla de 1 a 3 piezas.
DROP PROCEDURE IF EXISTS sp_panel_stock_bajo $$
CREATE PROCEDURE sp_panel_stock_bajo(IN p_limite INT)
BEGIN
    SELECT p.id, p.nombre, MIN(t.stock) AS minimo FROM productos p JOIN producto_tallas t ON t.producto_id = p.id
    WHERE p.activo = 1 AND t.stock BETWEEN 1 AND 3
    GROUP BY p.id, p.nombre ORDER BY minimo LIMIT p_limite;
END $$

-- Ofertas que terminan en los próximos 7 días.
DROP PROCEDURE IF EXISTS sp_panel_ofertas_por_vencer $$
CREATE PROCEDURE sp_panel_ofertas_por_vencer()
BEGIN
    SELECT id, nombre, oferta_hasta FROM productos
    WHERE activo = 1 AND precio_oferta IS NOT NULL AND precio_oferta < precio
      AND oferta_hasta BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ORDER BY oferta_hasta;
END $$

-- Ofertas cuya fecha ya pasó (el precio normal se muestra solo).
DROP PROCEDURE IF EXISTS sp_panel_ofertas_vencidas $$
CREATE PROCEDURE sp_panel_ofertas_vencidas(IN p_limite INT)
BEGIN
    SELECT id, nombre, oferta_hasta FROM productos
    WHERE precio_oferta IS NOT NULL AND oferta_hasta < CURDATE()
    ORDER BY oferta_hasta DESC LIMIT p_limite;
END $$

-- Últimos pedidos recibidos.
DROP PROCEDURE IF EXISTS sp_panel_ultimos_pedidos $$
CREATE PROCEDURE sp_panel_ultimos_pedidos(IN p_cantidad INT)
BEGIN
    SELECT * FROM pedidos ORDER BY creado_en DESC, id DESC LIMIT p_cantidad;
END $$

DELIMITER ;
