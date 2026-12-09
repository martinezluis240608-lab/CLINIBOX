-- Separa el acceso administrativo general del administrador de la tienda física.
ALTER TABLE usuarios
    MODIFY rol ENUM('paciente','medico','farmacia','admin','admin_tienda') NOT NULL;
