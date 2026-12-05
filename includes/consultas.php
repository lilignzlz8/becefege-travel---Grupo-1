<?php
/** Consultas de catálogo reutilizadas por varias páginas. */

/** SELECT base: solo paquetes visibles, de categorías y tipos de servicio activos. */
function sql_paquetes_publicos(): string
{
    return "SELECT p.*, c.nombre AS categoria, c.slug AS categoria_slug
            FROM paquetes p
            JOIN categorias c ON c.id = p.categoria_id AND c.activo = 1
            JOIN tipos_servicio t ON t.id = c.tipo_servicio_id AND t.activo = 1
            WHERE p.visible = 1";
}

function categorias_publicas(): array
{
    return q("SELECT c.id, c.nombre, c.slug, c.descripcion, COUNT(p.id) AS total
              FROM categorias c
              JOIN tipos_servicio t ON t.id = c.tipo_servicio_id AND t.activo = 1
              LEFT JOIN paquetes p ON p.categoria_id = c.id AND p.visible = 1
              WHERE c.activo = 1
              GROUP BY c.id ORDER BY c.orden, c.nombre")->fetchAll();
}
