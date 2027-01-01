
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `abonos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `abonos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,0) NOT NULL,
  `fecha` date NOT NULL,
  `nota` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_abonos_cotizacion` (`cotizacion_id`),
  CONSTRAINT `fk_abonos_cotizacion` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `agente_conversaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agente_conversaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `canal` varchar(20) NOT NULL DEFAULT 'simulador',
  `identificador` varchar(60) DEFAULT NULL,
  `nombre_contacto` varchar(120) DEFAULT NULL,
  `estado` enum('activa','calificado','derivada','cerrada') NOT NULL DEFAULT 'activa',
  `bot_activo` tinyint(1) NOT NULL DEFAULT 1,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `lead_id` bigint(20) unsigned DEFAULT NULL,
  `historial` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `agente_conversaciones_canal_identificador_index` (`canal`,`identificador`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ausencias_empleado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ausencias_empleado` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `empleado_id` bigint(20) unsigned NOT NULL,
  `fecha` date NOT NULL,
  `tipo` enum('dia_completo','media_manana','media_tarde','llegada_tarde') NOT NULL,
  `motivo` text DEFAULT NULL,
  `workera_permission_id` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ausencias_empleado_empleado_id_fecha_tipo_unique` (`empleado_id`,`fecha`,`tipo`),
  CONSTRAINT `ausencias_empleado_empleado_id_foreign` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `boleta_periodo_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `boleta_periodo_movimiento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `periodo` varchar(7) NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(14,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `boleta_periodo_movimiento_periodo_movimiento_id_unique` (`periodo`,`movimiento_id`),
  KEY `boleta_periodo_movimiento_movimiento_id_foreign` (`movimiento_id`),
  CONSTRAINT `boleta_periodo_movimiento_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `boleta_resumen_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `boleta_resumen_movimiento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `boleta_resumen_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(14,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `boleta_resumen_movimiento_boleta_resumen_id_movimiento_id_unique` (`boleta_resumen_id`,`movimiento_id`),
  KEY `boleta_resumen_movimiento_movimiento_id_foreign` (`movimiento_id`),
  CONSTRAINT `boleta_resumen_movimiento_boleta_resumen_id_foreign` FOREIGN KEY (`boleta_resumen_id`) REFERENCES `boleta_resumenes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `boleta_resumen_movimiento_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `boleta_resumenes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `boleta_resumenes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `periodo` varchar(7) NOT NULL,
  `forma_pago` varchar(30) NOT NULL,
  `total_boletas` int(10) unsigned NOT NULL DEFAULT 0,
  `monto_total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `conciliado` tinyint(1) NOT NULL DEFAULT 0,
  `conciliado_transbank` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `boleta_resumenes_periodo_forma_pago_unique` (`periodo`,`forma_pago`)
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cliente_contactos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cliente_contactos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cliente_id` bigint(20) unsigned NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `cargo` varchar(100) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cliente_contactos_cliente_id_index` (`cliente_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clientes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `clientes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `bsale_id` int(11) DEFAULT NULL,
  `first_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `identification` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `tipo_cliente` varchar(255) DEFAULT NULL,
  `razon_social` varchar(255) DEFAULT NULL,
  `giro` varchar(255) DEFAULT NULL,
  `descuento_productos` decimal(5,2) NOT NULL DEFAULT 0.00,
  `ciudad` varchar(255) DEFAULT NULL,
  `comuna` varchar(255) DEFAULT NULL,
  `latitud` decimal(10,7) DEFAULT NULL,
  `longitud` decimal(10,7) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `clientes_email_index` (`email`),
  KEY `clientes_identification_index` (`identification`),
  KEY `clientes_bsale_id_index` (`bsale_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7036 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `colores`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `colores` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `colores_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `colors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `colors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compra_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `compra_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `compra_id` bigint(20) unsigned NOT NULL,
  `pcp_id` bigint(20) unsigned DEFAULT NULL,
  `codigo` varchar(255) DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `cantidad` decimal(12,3) NOT NULL DEFAULT 1.000,
  `unidad` varchar(255) DEFAULT NULL,
  `precio_unitario` bigint(20) NOT NULL DEFAULT 0,
  `descuento` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_linea` bigint(20) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `compra_items_compra_id_foreign` (`compra_id`),
  KEY `compra_items_pcp_id_foreign` (`pcp_id`),
  CONSTRAINT `compra_items_compra_id_foreign` FOREIGN KEY (`compra_id`) REFERENCES `compras` (`id`) ON DELETE CASCADE,
  CONSTRAINT `compra_items_pcp_id_foreign` FOREIGN KEY (`pcp_id`) REFERENCES `producto_color_proveedor` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=990 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compra_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `compra_movimiento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `compra_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `nota` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `compra_movimiento_compra_id_movimiento_id_unique` (`compra_id`,`movimiento_id`),
  KEY `compra_movimiento_movimiento_id_foreign` (`movimiento_id`),
  CONSTRAINT `compra_movimiento_compra_id_foreign` FOREIGN KEY (`compra_id`) REFERENCES `compras` (`id`) ON DELETE CASCADE,
  CONSTRAINT `compra_movimiento_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5299 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compra_nc_aplicacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `compra_nc_aplicacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nc_id` bigint(20) unsigned NOT NULL,
  `factura_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `fecha` date NOT NULL,
  `nota` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `compra_nc_aplicacion_nc_id_foreign` (`nc_id`),
  KEY `compra_nc_aplicacion_factura_id_foreign` (`factura_id`),
  CONSTRAINT `compra_nc_aplicacion_factura_id_foreign` FOREIGN KEY (`factura_id`) REFERENCES `compras` (`id`) ON DELETE CASCADE,
  CONSTRAINT `compra_nc_aplicacion_nc_id_foreign` FOREIGN KEY (`nc_id`) REFERENCES `compras` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=47 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compras`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `compras` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `bsale_id` bigint(20) unsigned NOT NULL,
  `folio` int(11) NOT NULL,
  `tipo_dte` int(11) NOT NULL DEFAULT 46,
  `rut_emisor` varchar(20) DEFAULT NULL,
  `nombre_emisor` varchar(255) DEFAULT NULL,
  `fecha_emision` date DEFAULT NULL,
  `fecha_recepcion` date DEFAULT NULL,
  `neto` bigint(20) NOT NULL DEFAULT 0,
  `iva` bigint(20) NOT NULL DEFAULT 0,
  `total` bigint(20) NOT NULL DEFAULT 0,
  `estado` varchar(255) DEFAULT NULL,
  `categoria` varchar(100) DEFAULT NULL,
  `pagado_historico` tinyint(1) NOT NULL DEFAULT 0,
  `nc_referencia_id` bigint(20) unsigned DEFAULT NULL,
  `nc_revision_estado` enum('requiere_revision','reembolso_pendiente','aplicado','ignorado') DEFAULT NULL,
  `fecha_pago_historico` date DEFAULT NULL,
  `nota_historico` varchar(255) DEFAULT NULL,
  `xml_url` varchar(255) DEFAULT NULL,
  `pdf_url` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `stock_recibido_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `compras_bsale_id_unique` (`bsale_id`),
  KEY `compras_nc_referencia_id_foreign` (`nc_referencia_id`),
  CONSTRAINT `compras_nc_referencia_id_foreign` FOREIGN KEY (`nc_referencia_id`) REFERENCES `compras` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6093 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cotizacion_detalles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cotizacion_detalles` (
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `producto_id` bigint(20) unsigned DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `cantidad` decimal(10,2) NOT NULL DEFAULT 1.00,
  `precio_unitario` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `esVidrio` tinyint(1) NOT NULL DEFAULT 0,
  `ancho_mm` decimal(10,2) DEFAULT NULL,
  `alto_mm` decimal(10,2) DEFAULT NULL,
  `m2` decimal(10,4) DEFAULT NULL,
  `pulido` tinyint(1) NOT NULL DEFAULT 0,
  `winperfil_grafico` mediumtext DEFAULT NULL,
  `winperfil_grafico_png` mediumtext DEFAULT NULL,
  `tipo_item` enum('ventana','producto','winperfil','item_libre') NOT NULL DEFAULT 'ventana',
  `producto_lista_id` bigint(20) unsigned DEFAULT NULL,
  `lista_precio_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cotizacion_detalles_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `cotizacion_detalles_lista_precio_id_foreign` (`lista_precio_id`),
  KEY `cotizacion_detalles_tipo_item_index` (`tipo_item`),
  KEY `cotizacion_detalles_producto_lista_id_index` (`producto_lista_id`),
  CONSTRAINT `cotizacion_detalles_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cotizacion_detalles_lista_precio_id_foreign` FOREIGN KEY (`lista_precio_id`) REFERENCES `lista_precios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cotizacion_detalles_producto_lista_id_foreign` FOREIGN KEY (`producto_lista_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=36540 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cotizacion_estado_historial`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cotizacion_estado_historial` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `tipo` varchar(20) NOT NULL,
  `estado` varchar(60) DEFAULT NULL,
  `estado_anterior` varchar(60) DEFAULT NULL,
  `fecha` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cotizacion_estado_historial_cotizacion_id_tipo_index` (`cotizacion_id`,`tipo`),
  CONSTRAINT `cotizacion_estado_historial_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=63 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cotizacion_modificaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cotizacion_modificaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `tipo` varchar(20) NOT NULL,
  `oferta_anterior` varchar(20) DEFAULT NULL,
  `oferta_nueva` varchar(20) DEFAULT NULL,
  `total_anterior` decimal(14,2) DEFAULT NULL,
  `total_nuevo` decimal(14,2) DEFAULT NULL,
  `motivo` text DEFAULT NULL,
  `usuario_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cotizacion_modificaciones_cotizacion_id_index` (`cotizacion_id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cotizacion_pagos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cotizacion_pagos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `fecha` date NOT NULL,
  `monto` decimal(14,2) NOT NULL,
  `forma_pago` varchar(30) NOT NULL,
  `nro_transaccion` varchar(60) DEFAULT NULL,
  `documento_id` bigint(20) unsigned DEFAULT NULL,
  `ingreso_manual_id` bigint(20) unsigned DEFAULT NULL,
  `cuenta_como_abono` tinyint(1) NOT NULL DEFAULT 0,
  `nota` varchar(255) DEFAULT NULL,
  `origen` varchar(20) NOT NULL DEFAULT 'bot',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cotizacion_pagos_cotizacion_id_index` (`cotizacion_id`),
  KEY `cotizacion_pagos_documento_id_index` (`documento_id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cotizaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cotizaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `origen_id` bigint(20) unsigned DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `cliente_facturacion_id` bigint(20) unsigned DEFAULT NULL,
  `contacto_id` bigint(20) unsigned DEFAULT NULL,
  `contacto_nombre` varchar(150) DEFAULT NULL,
  `vendedor_id` bigint(20) unsigned NOT NULL,
  `fecha` date NOT NULL DEFAULT '2025-06-19',
  `estado_cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `pedido_proveedor` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_pedir_material` date DEFAULT NULL,
  `estado_produccion` enum('En Espera de Medidas','Lista para Corte','En Fabricación','Fabricadas OK','Instalada') DEFAULT NULL,
  `fecha_entrega` date DEFAULT NULL,
  `fecha_entrega_real` date DEFAULT NULL,
  `tipo_vidrio` enum('simple','termopanel') DEFAULT NULL,
  `fabricar_termopanel` tinyint(1) NOT NULL DEFAULT 0,
  `cortar_vidrio_cnc` tinyint(1) NOT NULL DEFAULT 0,
  `notas_operaciones` text DEFAULT NULL,
  `adjunto_winperfil` varchar(500) DEFAULT NULL,
  `winperfil_numero` int(10) unsigned DEFAULT NULL,
  `winperfil_serie` char(1) DEFAULT NULL,
  `winperfil_presupuesto` varchar(20) DEFAULT NULL,
  `winperfil_oferta` tinyint(3) unsigned DEFAULT NULL,
  `winperfil_numeros_previos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`winperfil_numeros_previos`)),
  `estado_tecnico` varchar(20) DEFAULT NULL,
  `tecnico_nota` varchar(255) DEFAULT NULL,
  `winperfil_synced_at` timestamp NULL DEFAULT NULL,
  `winperfil_precio_lock` tinyint(1) NOT NULL DEFAULT 0,
  `numero_documento_bsale` varchar(255) DEFAULT NULL,
  `id_documento_bsale` bigint(20) DEFAULT NULL,
  `fecha_documento_bsale` timestamp NULL DEFAULT NULL,
  `estado_facturacion` enum('aprobada','facturada','pagada','anulada') NOT NULL DEFAULT 'aprobada',
  `enviado_at` timestamp NULL DEFAULT NULL,
  `enviado_via` varchar(20) DEFAULT NULL,
  `enviado_a` varchar(120) DEFAULT NULL,
  `facturacion_cerrada` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `url_pdf_bsale` varchar(255) DEFAULT NULL,
  `token_bsale` varchar(255) DEFAULT NULL,
  `public_token` varchar(48) DEFAULT NULL,
  `material` varchar(255) DEFAULT 'PVC',
  `estado_obra` varchar(255) DEFAULT NULL,
  `oculto_operaciones` tinyint(1) NOT NULL DEFAULT 0,
  `postventa` tinyint(1) NOT NULL DEFAULT 0,
  `eett` varchar(255) DEFAULT NULL,
  `es_manual` tinyint(1) NOT NULL DEFAULT 0,
  `nombre_manual` varchar(255) DEFAULT NULL,
  `abono_manual` decimal(14,2) NOT NULL DEFAULT 0.00,
  `cant_manual` int(11) DEFAULT NULL,
  `m2_manual` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cotizaciones_public_token_unique` (`public_token`),
  KEY `cotizaciones_cliente_id_foreign` (`cliente_id`),
  KEY `cotizaciones_vendedor_id_foreign` (`vendedor_id`),
  KEY `cotizaciones_origen_id_foreign` (`origen_id`),
  KEY `cotizaciones_estado_cotizacion_id_foreign` (`estado_cotizacion_id`),
  KEY `cotizaciones_cliente_facturacion_id_foreign` (`cliente_facturacion_id`),
  KEY `cotizaciones_es_manual_index` (`es_manual`),
  KEY `idx_cotizacion_winperfil` (`winperfil_numero`,`winperfil_serie`),
  CONSTRAINT `cotizaciones_cliente_facturacion_id_foreign` FOREIGN KEY (`cliente_facturacion_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cotizaciones_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`),
  CONSTRAINT `cotizaciones_estado_cotizacion_id_foreign` FOREIGN KEY (`estado_cotizacion_id`) REFERENCES `estados_cotizacion` (`id`),
  CONSTRAINT `cotizaciones_origen_id_foreign` FOREIGN KEY (`origen_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cotizaciones_vendedor_id_foreign` FOREIGN KEY (`vendedor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=926 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cotizacions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cotizacions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documento_cotizacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `documento_cotizacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `documento_facturacion_id` bigint(20) unsigned NOT NULL,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_cot_unique` (`documento_facturacion_id`,`cotizacion_id`),
  KEY `documento_cotizacion_cotizacion_id_index` (`cotizacion_id`),
  CONSTRAINT `documento_cotizacion_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `documento_cotizacion_documento_facturacion_id_foreign` FOREIGN KEY (`documento_facturacion_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documento_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `documento_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `documento_facturacion_id` bigint(20) unsigned NOT NULL,
  `producto_id` bigint(20) unsigned DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `cantidad` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `precio_unitario` int(11) NOT NULL DEFAULT 0,
  `descuento` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_neto` int(11) NOT NULL DEFAULT 0,
  `es_vidrio` tinyint(1) NOT NULL DEFAULT 0,
  `ancho` int(10) unsigned DEFAULT NULL,
  `alto` int(10) unsigned DEFAULT NULL,
  `piezas` int(10) unsigned DEFAULT NULL,
  `pulido` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `documento_items_documento_facturacion_id_foreign` (`documento_facturacion_id`),
  KEY `documento_items_producto_id_index` (`producto_id`),
  KEY `documento_items_es_vidrio_index` (`es_vidrio`),
  CONSTRAINT `documento_items_documento_facturacion_id_foreign` FOREIGN KEY (`documento_facturacion_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2663 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documentos_facturacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `documentos_facturacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `bsale_cliente_rut` varchar(30) DEFAULT NULL,
  `bsale_cliente_nombre` varchar(255) DEFAULT NULL,
  `tipo` enum('anticipo','saldo','total') NOT NULL,
  `porcentaje` decimal(5,2) NOT NULL,
  `monto` decimal(12,0) NOT NULL,
  `neto` bigint(20) DEFAULT NULL,
  `tipo_documento_bsale_id` int(11) DEFAULT NULL,
  `nc_referencia_df_id` bigint(20) unsigned DEFAULT NULL,
  `nc_revision_estado` enum('requiere_revision','reembolso_pendiente','aplicado','ignorado') DEFAULT NULL,
  `nro_comprobante_transbank` varchar(50) DEFAULT NULL,
  `pagado_con_tarjeta` tinyint(1) DEFAULT NULL COMMENT 'Confirmado por Bsale payments API: el doc recibió un pago con tarjeta',
  `payment_type_id` tinyint(3) unsigned DEFAULT NULL,
  `forma_pago` varchar(30) DEFAULT NULL,
  `monto_cobrado_manual` decimal(14,2) DEFAULT NULL,
  `chipax_monto_por_cobrar` decimal(14,2) DEFAULT NULL,
  `chipax_cobranza_synced_at` timestamp NULL DEFAULT NULL,
  `cobrado_manual_nota` varchar(255) DEFAULT NULL,
  `estado` enum('pendiente','emitido','anulado') NOT NULL DEFAULT 'pendiente',
  `id_documento_bsale` varchar(255) DEFAULT NULL,
  `numero_documento_bsale` varchar(255) DEFAULT NULL,
  `url_pdf_bsale` varchar(255) DEFAULT NULL,
  `fecha_emision` date DEFAULT NULL,
  `nota` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `ultimo_envio_via` varchar(20) DEFAULT NULL,
  `ultimo_envio_a` varchar(150) DEFAULT NULL,
  `ultimo_envio_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_docfact_cotizacion` (`cotizacion_id`),
  KEY `documentos_facturacion_cliente_id_foreign` (`cliente_id`),
  KEY `documentos_facturacion_nc_referencia_df_id_foreign` (`nc_referencia_df_id`),
  CONSTRAINT `documentos_facturacion_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `documentos_facturacion_nc_referencia_df_id_foreign` FOREIGN KEY (`nc_referencia_df_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_docfact_cotizacion` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3217 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `empleados`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `empleados` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `chipax_id` bigint(20) unsigned DEFAULT NULL,
  `workera_code` varchar(50) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `nombre` varchar(120) NOT NULL,
  `rut` varchar(12) NOT NULL,
  `cargo` varchar(100) DEFAULT NULL,
  `sueldo_base` decimal(12,2) NOT NULL,
  `fecha_ingreso` date NOT NULL,
  `fecha_egreso` date DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `banco` varchar(60) DEFAULT NULL,
  `cuenta_bancaria` varchar(30) DEFAULT NULL,
  `tipo_cuenta` varchar(20) DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `empleados_rut_unique` (`rut`),
  UNIQUE KEY `empleados_chipax_id_unique` (`chipax_id`),
  UNIQUE KEY `empleados_workera_code_unique` (`workera_code`)
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `estado_cotizacions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estado_cotizacions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `estados_cotizacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estados_cotizacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `estados_cotizacion_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `etapas_produccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `etapas_produccion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `etapa` enum('corte_perfiles','corte_vidrio','fabricacion_termopanel','armado','vidriado','junquillos','control','instalacion','entrega') NOT NULL,
  `estado` enum('pendiente','en_progreso','completado') NOT NULL DEFAULT 'pendiente',
  `empleado_id` bigint(20) unsigned DEFAULT NULL,
  `fecha_inicio` date DEFAULT NULL,
  `fecha_fin_estimada` date DEFAULT NULL,
  `fecha_fin_real` date DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `etapas_produccion_cotizacion_id_etapa_unique` (`cotizacion_id`,`etapa`),
  KEY `etapas_produccion_empleado_id_foreign` (`empleado_id`),
  CONSTRAINT `etapas_produccion_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `etapas_produccion_empleado_id_foreign` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gasto_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gasto_movimiento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `gasto_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `nota` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gasto_movimiento_gasto_id_movimiento_id_unique` (`gasto_id`,`movimiento_id`),
  KEY `gasto_movimiento_movimiento_id_foreign` (`movimiento_id`),
  CONSTRAINT `gasto_movimiento_gasto_id_foreign` FOREIGN KEY (`gasto_id`) REFERENCES `gastos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `gasto_movimiento_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=284 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gastos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gastos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `chipax_id` bigint(20) unsigned DEFAULT NULL,
  `chipax_tipo` varchar(30) DEFAULT NULL,
  `chipax_proveedor` varchar(255) DEFAULT NULL,
  `fecha` date NOT NULL,
  `descripcion` varchar(255) NOT NULL,
  `categoria` varchar(100) DEFAULT NULL,
  `monto` decimal(12,2) NOT NULL,
  `proveedor` varchar(255) DEFAULT NULL,
  `numero_documento` varchar(100) DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `pagado_historico` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_pago_historico` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gastos_chipax_id_tipo_unique` (`chipax_id`,`chipax_tipo`)
) ENGINE=InnoDB AUTO_INCREMENT=739 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `horas_extra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `horas_extra` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `empleado_id` bigint(20) unsigned NOT NULL,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `fecha` date NOT NULL,
  `horas` decimal(4,2) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `autorizado_workera` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `horas_extra_empleado_id_foreign` (`empleado_id`),
  KEY `horas_extra_cotizacion_id_foreign` (`cotizacion_id`),
  CONSTRAINT `horas_extra_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `horas_extra_empleado_id_foreign` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ia_mensajes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ia_mensajes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rol` enum('user','assistant') NOT NULL,
  `contenido` text NOT NULL,
  `acciones_ejecutadas` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`acciones_ejecutadas`)),
  `origen` enum('app','whatsapp','workera') NOT NULL DEFAULT 'app',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=53 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `incidentes_produccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `incidentes_produccion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `descripcion` text NOT NULL,
  `tipo` enum('rotura_vidrio','retraso','material_faltante','instalacion','otro') NOT NULL,
  `estado` enum('abierto','en_resolucion','resuelto') NOT NULL DEFAULT 'abierto',
  `accion_requerida` text DEFAULT NULL,
  `empleado_responsable_id` bigint(20) unsigned DEFAULT NULL,
  `fecha_limite_resolucion` date DEFAULT NULL,
  `fecha_resuelto` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `incidentes_produccion_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `incidentes_produccion_empleado_responsable_id_foreign` (`empleado_responsable_id`),
  CONSTRAINT `incidentes_produccion_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `incidentes_produccion_empleado_responsable_id_foreign` FOREIGN KEY (`empleado_responsable_id`) REFERENCES `empleados` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ingreso_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ingreso_movimiento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ingreso_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ingreso_movimiento_ingreso_id_movimiento_id_unique` (`ingreso_id`,`movimiento_id`),
  KEY `ingreso_movimiento_movimiento_id_foreign` (`movimiento_id`),
  CONSTRAINT `ingreso_movimiento_ingreso_id_foreign` FOREIGN KEY (`ingreso_id`) REFERENCES `ingresos_manuales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ingreso_movimiento_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=520 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ingresos_manuales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ingresos_manuales` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `chipax_id` bigint(20) unsigned DEFAULT NULL,
  `chipax_folio` int(10) unsigned DEFAULT NULL,
  `transbank_transaccion_id` bigint(20) unsigned DEFAULT NULL,
  `fecha` date NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `monto` decimal(12,2) NOT NULL,
  `categoria` varchar(255) NOT NULL DEFAULT 'Ingreso',
  `notas` text DEFAULT NULL,
  `pagado_historico` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_pago_historico` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ingresos_manuales_chipax_id_unique` (`chipax_id`),
  KEY `ingresos_manuales_transbank_transaccion_id_foreign` (`transbank_transaccion_id`),
  KEY `ingresos_manuales_cotizacion_id_index` (`cotizacion_id`),
  CONSTRAINT `ingresos_manuales_transbank_transaccion_id_foreign` FOREIGN KEY (`transbank_transaccion_id`) REFERENCES `transbank_transacciones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=164 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventario_movimientos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventario_movimientos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `producto_id` bigint(20) unsigned NOT NULL,
  `color_id` bigint(20) unsigned DEFAULT NULL,
  `cantidad` decimal(12,2) NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `referencia_tipo` varchar(40) DEFAULT NULL,
  `referencia_id` bigint(20) unsigned DEFAULT NULL,
  `nota` varchar(255) DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inventario_movimientos_producto_id_color_id_index` (`producto_id`,`color_id`),
  KEY `inventario_movimientos_tipo_index` (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leads` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `categoria` enum('venta','postventa') NOT NULL DEFAULT 'venta',
  `nombre` varchar(120) DEFAULT NULL,
  `telefono` varchar(40) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `comuna` varchar(80) DEFAULT NULL,
  `tipo_producto` varchar(40) DEFAULT NULL,
  `material` varchar(20) DEFAULT NULL,
  `tipo_obra` varchar(40) DEFAULT NULL,
  `detalle` text DEFAULT NULL,
  `presupuesto_aprox` varchar(60) DEFAULT NULL,
  `origen` varchar(20) NOT NULL DEFAULT 'whatsapp',
  `estado` enum('nuevo','contactado','convertido','descartado') NOT NULL DEFAULT 'nuevo',
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `conversacion_id` bigint(20) unsigned DEFAULT NULL,
  `vendedor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `leads_estado_index` (`estado`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lista_precios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lista_precios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `producto_id` bigint(20) unsigned NOT NULL,
  `color_id` bigint(20) unsigned DEFAULT NULL,
  `proveedor_sugerido_id` bigint(20) unsigned DEFAULT NULL,
  `producto_color_proveedor_id` bigint(20) unsigned DEFAULT NULL,
  `precio_costo` decimal(12,2) NOT NULL DEFAULT 0.00,
  `margen` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Porcentaje de margen',
  `precio_venta` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vigencia_desde` date DEFAULT NULL,
  `vigencia_hasta` date DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_producto_color` (`producto_id`,`color_id`),
  KEY `lista_precios_producto_id_foreign` (`producto_id`),
  KEY `lista_precios_producto_id_index` (`producto_id`),
  KEY `lista_precios_activo_index` (`activo`),
  KEY `lista_precios_producto_color_proveedor_id_foreign` (`producto_color_proveedor_id`),
  KEY `lista_precios_producto_color_proveedor_id_index` (`producto_color_proveedor_id`),
  KEY `lista_precios_color_id_foreign` (`color_id`),
  KEY `lista_precios_proveedor_sugerido_id_foreign` (`proveedor_sugerido_id`),
  CONSTRAINT `lista_precios_color_id_foreign` FOREIGN KEY (`color_id`) REFERENCES `colores` (`id`) ON DELETE SET NULL,
  CONSTRAINT `lista_precios_producto_color_proveedor_id_foreign` FOREIGN KEY (`producto_color_proveedor_id`) REFERENCES `producto_color_proveedor` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lista_precios_producto_id_foreign` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lista_precios_proveedor_sugerido_id_foreign` FOREIGN KEY (`proveedor_sugerido_id`) REFERENCES `proveedors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `materials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=186 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `movimientos_bancarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `movimientos_bancarios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `chipax_id` bigint(20) unsigned DEFAULT NULL,
  `chipax_cuenta_id` int(10) unsigned DEFAULT NULL,
  `cuenta` varchar(30) NOT NULL,
  `fecha_contable` date NOT NULL,
  `fecha_hora_mov` datetime DEFAULT NULL,
  `fecha_valor` date DEFAULT NULL,
  `descripcion` varchar(255) NOT NULL,
  `glosa` text DEFAULT NULL,
  `monto` decimal(15,2) NOT NULL,
  `tipo` char(1) NOT NULL,
  `numero_documento` varchar(50) DEFAULT NULL,
  `saldo_disponible` decimal(15,2) DEFAULT NULL,
  `bch_codigo` varchar(50) DEFAULT NULL,
  `raw` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`raw`)),
  `compra_id` bigint(20) unsigned DEFAULT NULL,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `categoria` varchar(80) DEFAULT NULL,
  `nota` text DEFAULT NULL,
  `conciliado` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `movimientos_bancarios_chipax_id_unique` (`chipax_id`),
  KEY `movimientos_bancarios_cuenta_fecha_contable_index` (`cuenta`,`fecha_contable`),
  KEY `movimientos_bancarios_conciliado_index` (`conciliado`),
  KEY `movimientos_bancarios_compra_id_foreign` (`compra_id`),
  KEY `movimientos_bancarios_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `mov_busqueda` (`cuenta`,`fecha_contable`,`monto`),
  CONSTRAINT `movimientos_bancarios_compra_id_foreign` FOREIGN KEY (`compra_id`) REFERENCES `compras` (`id`) ON DELETE SET NULL,
  CONSTRAINT `movimientos_bancarios_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10195 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ordenes_compra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ordenes_compra` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `numero` varchar(255) DEFAULT NULL,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `proveedor_id` bigint(20) unsigned DEFAULT NULL,
  `proveedor_nombre` varchar(255) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`items`)),
  `estado` varchar(255) NOT NULL DEFAULT 'generada',
  `enviado_at` timestamp NULL DEFAULT NULL,
  `enviado_via` varchar(255) DEFAULT NULL,
  `enviado_a` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ordenes_compra_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `ordenes_compra_proveedor_id_foreign` (`proveedor_id`),
  KEY `ordenes_compra_created_by_foreign` (`created_by`),
  CONSTRAINT `ordenes_compra_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ordenes_compra_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ordenes_compra_proveedor_id_foreign` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pagos_empleado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pagos_empleado` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `chipax_remuneracion_id` bigint(20) unsigned DEFAULT NULL,
  `empleado_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned DEFAULT NULL,
  `periodo` date NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `tipo` varchar(30) NOT NULL DEFAULT 'sueldo',
  `pagado` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_pago` date DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pagos_empleado_chipax_remuneracion_id_unique` (`chipax_remuneracion_id`),
  UNIQUE KEY `pagos_empleado_chipax_rem_unique` (`chipax_remuneracion_id`),
  KEY `pagos_empleado_movimiento_id_foreign` (`movimiento_id`),
  KEY `pagos_empleado_empleado_id_idx` (`empleado_id`),
  CONSTRAINT `pagos_empleado_empleado_id_foreign` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pagos_empleado_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=977 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `producto_color_proveedor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `producto_color_proveedor` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `producto_id` bigint(20) unsigned DEFAULT NULL,
  `proveedor_id` bigint(20) unsigned DEFAULT NULL,
  `color_id` bigint(20) unsigned DEFAULT NULL,
  `codigo_proveedor` varchar(255) DEFAULT NULL,
  `costo` int(11) DEFAULT NULL,
  `stock` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `receta_termopanel_id` bigint(20) unsigned DEFAULT NULL,
  `receta_termopanel_numero` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `producto_color_proveedor_producto_id_foreign` (`producto_id`),
  KEY `producto_color_proveedor_proveedor_id_foreign` (`proveedor_id`),
  KEY `producto_color_proveedor_color_id_foreign` (`color_id`),
  CONSTRAINT `producto_color_proveedor_color_id_foreign` FOREIGN KEY (`color_id`) REFERENCES `colores` (`id`) ON DELETE CASCADE,
  CONSTRAINT `producto_color_proveedor_producto_id_foreign` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `producto_color_proveedor_proveedor_id_foreign` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=609 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `producto_formatos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `producto_formatos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `producto_id` bigint(20) unsigned NOT NULL,
  `proveedor_id` bigint(20) unsigned DEFAULT NULL,
  `color_id` bigint(20) unsigned DEFAULT NULL,
  `codigo_proveedor` varchar(255) DEFAULT NULL,
  `formato` varchar(20) NOT NULL,
  `modo_precio` varchar(20) NOT NULL,
  `contenido` decimal(18,6) DEFAULT NULL,
  `unidad_contenido` varchar(10) DEFAULT NULL,
  `unidad_consumo` varchar(10) NOT NULL,
  `factor` decimal(18,8) DEFAULT NULL,
  `precio_ingresado` decimal(14,4) NOT NULL,
  `precio_con_iva` tinyint(1) NOT NULL DEFAULT 0,
  `descuento_pct` decimal(5,2) NOT NULL DEFAULT 0.00,
  `origen` varchar(20) NOT NULL DEFAULT 'manual',
  `compra_item_id` bigint(20) unsigned DEFAULT NULL,
  `fecha_precio` date DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'propuesto',
  `nota` text DEFAULT NULL,
  `creado_por` bigint(20) unsigned DEFAULT NULL,
  `confirmado_por` bigint(20) unsigned DEFAULT NULL,
  `confirmado_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `producto_formatos_producto_id_index` (`producto_id`),
  KEY `producto_formatos_proveedor_id_index` (`proveedor_id`),
  KEY `producto_formatos_compra_item_id_index` (`compra_item_id`),
  KEY `producto_formatos_estado_index` (`estado`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `productos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `productos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `tipo` enum('perfil','vidrio','herraje','accesorio') NOT NULL,
  `tipo_producto_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `largo_total` decimal(8,2) DEFAULT NULL,
  `peso_por_metro` decimal(8,3) DEFAULT NULL,
  `unidad_id` bigint(20) unsigned DEFAULT NULL,
  `controla_stock` tinyint(1) NOT NULL DEFAULT 0,
  `disponible_cotizacion` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `productos_unidad_id_foreign` (`unidad_id`),
  KEY `productos_tipo_producto_id_foreign` (`tipo_producto_id`),
  CONSTRAINT `productos_tipo_producto_id_foreign` FOREIGN KEY (`tipo_producto_id`) REFERENCES `tipos_producto` (`id`) ON DELETE SET NULL,
  CONSTRAINT `productos_unidad_id_foreign` FOREIGN KEY (`unidad_id`) REFERENCES `unidades` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=280 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `proveedor_equivalencias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proveedor_equivalencias` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `proveedor` varchar(40) NOT NULL,
  `codigo_pedido` varchar(80) NOT NULL,
  `codigo_proveedor` varchar(80) NOT NULL,
  `nota` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `proveedor_equivalencias_proveedor_codigo_pedido_unique` (`proveedor`,`codigo_pedido`),
  KEY `proveedor_equivalencias_proveedor_index` (`proveedor`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `proveedors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proveedors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `contacto` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `telefono` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `proyecto_abonos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proyecto_abonos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `fecha` date NOT NULL,
  `monto` decimal(14,2) NOT NULL,
  `nota` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `proyecto_abonos_cotizacion_id_index` (`cotizacion_id`),
  CONSTRAINT `proyecto_abonos_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recetas_termopanel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `recetas_termopanel` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(120) NOT NULL,
  `nota` text DEFAULT NULL,
  `activa` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `recetas_termopanel_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recetas_termopanel_versiones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `recetas_termopanel_versiones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `receta_id` bigint(20) unsigned NOT NULL,
  `numero` int(10) unsigned NOT NULL,
  `ancho_mm` decimal(10,2) NOT NULL,
  `alto_mm` decimal(10,2) NOT NULL,
  `componentes` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`componentes`)),
  `resultado` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`resultado`)),
  `total` decimal(14,2) DEFAULT NULL,
  `estado_total` varchar(20) NOT NULL,
  `comentario` varchar(255) DEFAULT NULL,
  `creado_por` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `recetas_termopanel_versiones_receta_id_numero_unique` (`receta_id`,`numero`),
  KEY `recetas_termopanel_versiones_receta_id_index` (`receta_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recordatorios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `recordatorios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `titulo` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `fecha` date NOT NULL,
  `hora` time DEFAULT NULL,
  `tipo` enum('llamada','reunion','tarea','pago','seguimiento','entrega','otro') NOT NULL DEFAULT 'tarea',
  `estado` enum('pendiente','completado','cancelado') NOT NULL DEFAULT 'pendiente',
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `empleado_id` bigint(20) unsigned DEFAULT NULL,
  `origen` enum('app','ia','workera') NOT NULL DEFAULT 'app',
  `completado_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `recordatorios_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `recordatorios_cliente_id_foreign` (`cliente_id`),
  KEY `recordatorios_empleado_id_foreign` (`empleado_id`),
  KEY `recordatorios_fecha_estado_index` (`fecha`,`estado`),
  CONSTRAINT `recordatorios_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `recordatorios_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `recordatorios_empleado_id_foreign` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reglas_categoria_proveedor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reglas_categoria_proveedor` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rut_emisor` varchar(20) NOT NULL,
  `nombre_emisor` varchar(255) DEFAULT NULL,
  `categoria` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reglas_categoria_proveedor_rut_emisor_unique` (`rut_emisor`)
) ENGINE=InnoDB AUTO_INCREMENT=123 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reglas_conciliacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reglas_conciliacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `patron` varchar(200) NOT NULL,
  `categoria` varchar(80) NOT NULL,
  `tipo` char(1) NOT NULL DEFAULT 'A',
  `prioridad` smallint(5) unsigned NOT NULL DEFAULT 100,
  `activa` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reglas_conciliacion_tipo_activa_prioridad_index` (`tipo`,`activa`,`prioridad`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permission` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint(20) unsigned NOT NULL,
  `permission_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_permission_role_id_permission_id_unique` (`role_id`,`permission_id`),
  KEY `role_permission_permission_id_foreign` (`permission_id`),
  CONSTRAINT `role_permission_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_permission_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=51 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sync_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sync_runs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `comando` varchar(40) NOT NULL DEFAULT 'sync:diario',
  `started_at` timestamp NULL DEFAULT NULL,
  `finished_at` timestamp NULL DEFAULT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT 0,
  `ventas_nuevas` int(11) NOT NULL DEFAULT 0,
  `compras_nuevas` int(11) NOT NULL DEFAULT 0,
  `clientes_nuevos` int(11) NOT NULL DEFAULT 0,
  `detalle` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tipos_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tipos_material` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `margen` decimal(5,4) NOT NULL DEFAULT 0.5000,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tipos_material_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tipos_producto`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tipos_producto` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tipos_producto_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tipos_ventana`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tipos_ventana` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `material_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tipos_ventana_material_id_foreign` (`material_id`),
  CONSTRAINT `tipos_ventana_material_id_foreign` FOREIGN KEY (`material_id`) REFERENCES `tipos_material` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=63 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transbank_abonos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transbank_abonos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `archivo_id` bigint(20) unsigned NOT NULL,
  `fecha_abono` date NOT NULL,
  `total_venta_bruta` bigint(20) NOT NULL DEFAULT 0,
  `total_comision` bigint(20) NOT NULL DEFAULT 0,
  `total_iva_comision` bigint(20) NOT NULL DEFAULT 0,
  `total_venta_neta` bigint(20) NOT NULL DEFAULT 0,
  `total_servicio` bigint(20) NOT NULL DEFAULT 0,
  `net_abono` bigint(20) NOT NULL DEFAULT 0,
  `movimiento_bancario_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `transbank_abonos_movimiento_bancario_id_foreign` (`movimiento_bancario_id`),
  KEY `transbank_abonos_archivo_id_fecha_abono_index` (`archivo_id`,`fecha_abono`),
  CONSTRAINT `transbank_abonos_archivo_id_foreign` FOREIGN KEY (`archivo_id`) REFERENCES `transbank_archivos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `transbank_abonos_movimiento_bancario_id_foreign` FOREIGN KEY (`movimiento_bancario_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=300 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transbank_archivos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transbank_archivos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `periodo` varchar(7) NOT NULL,
  `tipo` enum('credito','debito','prepago') NOT NULL,
  `nombre_archivo` varchar(255) NOT NULL,
  `rut_empresa` varchar(20) DEFAULT NULL,
  `total_ventas` bigint(20) NOT NULL DEFAULT 0,
  `total_comision` bigint(20) NOT NULL DEFAULT 0,
  `total_iva_comision` bigint(20) NOT NULL DEFAULT 0,
  `total_servicio` bigint(20) NOT NULL DEFAULT 0,
  `total_iva_servicio` bigint(20) NOT NULL DEFAULT 0,
  `total_abono` bigint(20) NOT NULL DEFAULT 0,
  `cantidad_transacciones` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transbank_archivos_periodo_tipo_unique` (`periodo`,`tipo`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transbank_deposito_movimientos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transbank_deposito_movimientos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `periodo` char(7) NOT NULL,
  `fecha_abono` date NOT NULL,
  `movimiento_bancario_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tdm_deposito_mov_unique` (`periodo`,`fecha_abono`,`movimiento_bancario_id`),
  KEY `transbank_deposito_movimientos_movimiento_bancario_id_index` (`movimiento_bancario_id`),
  CONSTRAINT `transbank_deposito_movimientos_movimiento_bancario_id_foreign` FOREIGN KEY (`movimiento_bancario_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=136 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transbank_factura`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transbank_factura` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transaccion_id` bigint(20) unsigned NOT NULL,
  `documento_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transbank_factura_transaccion_id_unique` (`transaccion_id`),
  UNIQUE KEY `transbank_factura_documento_id_unique` (`documento_id`),
  CONSTRAINT `transbank_factura_documento_id_foreign` FOREIGN KEY (`documento_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE CASCADE,
  CONSTRAINT `transbank_factura_transaccion_id_foreign` FOREIGN KEY (`transaccion_id`) REFERENCES `transbank_transacciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=271 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transbank_transacciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transbank_transacciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `abono_id` bigint(20) unsigned NOT NULL,
  `tipo` enum('Venta','Servicio','Anulacion') NOT NULL,
  `fecha_movimiento` datetime DEFAULT NULL,
  `tipo_tarjeta` varchar(30) DEFAULT NULL,
  `monto_original` bigint(20) NOT NULL DEFAULT 0,
  `monto_comision` bigint(20) NOT NULL DEFAULT 0,
  `iva_comision` bigint(20) NOT NULL DEFAULT 0,
  `total_abono` bigint(20) NOT NULL DEFAULT 0,
  `monto_servicio` bigint(20) NOT NULL DEFAULT 0,
  `iva_servicio` bigint(20) NOT NULL DEFAULT 0,
  `nro_voucher` varchar(30) DEFAULT NULL,
  `codigo_autorizacion` varchar(20) DEFAULT NULL,
  `tipo_documento` varchar(20) DEFAULT NULL,
  `nro_tarjeta` varchar(30) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `transbank_transacciones_abono_id_index` (`abono_id`),
  CONSTRAINT `transbank_transacciones_abono_id_foreign` FOREIGN KEY (`abono_id`) REFERENCES `transbank_abonos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=669 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unidades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `unidades` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `requiere_division` tinyint(1) NOT NULL DEFAULT 0,
  `descripcion` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unidades_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unidads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `unidads` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `role_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_role_id_foreign` (`role_id`),
  CONSTRAINT `users_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `venta_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `venta_movimiento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `venta_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `nota` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `venta_movimiento_venta_id_movimiento_id_unique` (`venta_id`,`movimiento_id`),
  KEY `venta_movimiento_movimiento_id_foreign` (`movimiento_id`),
  CONSTRAINT `venta_movimiento_movimiento_id_foreign` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos_bancarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `venta_movimiento_venta_id_foreign` FOREIGN KEY (`venta_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=531 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `venta_nc_aplicacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `venta_nc_aplicacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nc_id` bigint(20) unsigned NOT NULL,
  `factura_id` bigint(20) unsigned NOT NULL,
  `monto` decimal(12,2) NOT NULL,
  `fecha` date NOT NULL,
  `nota` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `venta_nc_aplicacion_nc_id_foreign` (`nc_id`),
  KEY `venta_nc_aplicacion_factura_id_foreign` (`factura_id`),
  CONSTRAINT `venta_nc_aplicacion_factura_id_foreign` FOREIGN KEY (`factura_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE CASCADE,
  CONSTRAINT `venta_nc_aplicacion_nc_id_foreign` FOREIGN KEY (`nc_id`) REFERENCES `documentos_facturacion` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ventana_accesorios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ventana_accesorios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ventana_materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ventana_materials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ventana_tipo_aperturas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ventana_tipo_aperturas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ventanas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ventanas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned NOT NULL,
  `tipo_ventana_id` bigint(20) unsigned NOT NULL,
  `ancho` int(11) NOT NULL,
  `alto` int(11) NOT NULL,
  `color_id` bigint(20) unsigned NOT NULL,
  `producto_vidrio_proveedor_id` varchar(255) NOT NULL,
  `costo` decimal(12,2) NOT NULL,
  `precio` decimal(12,2) NOT NULL,
  `hojas_totales` int(11) DEFAULT NULL,
  `hojas_moviles` int(11) DEFAULT NULL,
  `hoja_movil_seleccionada` int(11) DEFAULT NULL,
  `hoja1_al_frente` tinyint(1) DEFAULT NULL,
  `ancho_izquierda` int(11) DEFAULT NULL,
  `ancho_centro` int(11) DEFAULT NULL,
  `ancho_derecha` int(11) DEFAULT NULL,
  `tipo_ventana_izquierda` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tipo_ventana_izquierda`)),
  `tipo_ventana_centro` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tipo_ventana_centro`)),
  `tipo_ventana_derecha` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tipo_ventana_derecha`)),
  `config` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`config`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 1,
  `costo_unitario` int(11) DEFAULT NULL,
  `precio_unitario` int(11) DEFAULT NULL,
  `imagen` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ventanas_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `ventanas_tipo_ventana_id_foreign` (`tipo_ventana_id`),
  KEY `ventanas_color_id_foreign` (`color_id`),
  CONSTRAINT `ventanas_color_id_foreign` FOREIGN KEY (`color_id`) REFERENCES `colores` (`id`),
  CONSTRAINT `ventanas_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ventanas_tipo_ventana_id_foreign` FOREIGN KEY (`tipo_ventana_id`) REFERENCES `tipos_ventana` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=215 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `visita_empleado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `visita_empleado` (
  `visita_id` bigint(20) unsigned NOT NULL,
  `empleado_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`visita_id`,`empleado_id`),
  KEY `visita_empleado_empleado_id_foreign` (`empleado_id`),
  CONSTRAINT `visita_empleado_empleado_id_foreign` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`) ON DELETE CASCADE,
  CONSTRAINT `visita_empleado_visita_id_foreign` FOREIGN KEY (`visita_id`) REFERENCES `visitas_cliente` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `visitas_cliente`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `visitas_cliente` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `cliente_id` bigint(20) unsigned DEFAULT NULL,
  `tipo` enum('medicion','instalacion','postventa','otro') NOT NULL,
  `fecha` date NOT NULL,
  `hora` time DEFAULT NULL,
  `estado` enum('programada','realizada','cancelada') NOT NULL DEFAULT 'programada',
  `notas` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `visitas_cliente_cotizacion_id_foreign` (`cotizacion_id`),
  KEY `visitas_cliente_cliente_id_foreign` (`cliente_id`),
  CONSTRAINT `visitas_cliente_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `visitas_cliente_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `winperfil_pedidos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `winperfil_pedidos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cotizacion_id` bigint(20) unsigned DEFAULT NULL,
  `numero_presupuesto` int(10) unsigned NOT NULL,
  `serie` char(1) NOT NULL,
  `codigo_enlace` varchar(255) DEFAULT NULL,
  `codigo_fase` varchar(255) DEFAULT NULL,
  `base` decimal(12,2) DEFAULT NULL,
  `iva` decimal(5,2) DEFAULT NULL,
  `estado_general` varchar(50) DEFAULT NULL,
  `estado_produccion` varchar(50) DEFAULT NULL,
  `raw_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`raw_data`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_winperfil_pedido` (`numero_presupuesto`,`serie`),
  KEY `winperfil_pedidos_cotizacion_id_index` (`cotizacion_id`),
  CONSTRAINT `winperfil_pedidos_cotizacion_id_foreign` FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

