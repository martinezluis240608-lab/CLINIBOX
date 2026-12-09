<?php

namespace App\Models;

use Throwable;

class User extends Model
{
    protected string $table = 'usuarios';

    public function findByEmail(string $email): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM usuarios WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        return $user ?: null;
    }

    public function findByLogin(string $identifier): ?array
    {
        $statement = $this->db->prepare(
            'SELECT * FROM usuarios
             WHERE email = :email OR (rol = \'admin\' AND nombre = :nombre)
             ORDER BY CASE WHEN email = :email_order THEN 0 ELSE 1 END
             LIMIT 1'
        );
        $statement->execute([
            'email' => $identifier,
            'nombre' => $identifier,
            'email_order' => $identifier,
        ]);
        $user = $statement->fetch();

        return $user ?: null;
    }

    public function countActiveAdmins(): int
    {
        $statement = $this->db->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'admin' AND estado = 'activo'");

        return (int) $statement->fetchColumn();
    }

    public function activeAdmins(): array
    {
        $statement = $this->db->query(
            "SELECT id, nombre, email, created_at FROM usuarios WHERE rol = 'admin' AND estado = 'activo' ORDER BY nombre"
        );

        return $statement->fetchAll();
    }

    public function storeAdministrators(): array
    {
        $statement = $this->db->query(
            "SELECT id, nombre, email, estado, created_at FROM usuarios
             WHERE rol = 'admin_tienda' ORDER BY nombre, id"
        );

        return $statement->fetchAll();
    }

    public function doctors(): array
    {
        $statement = $this->db->query(
            "SELECT u.id AS user_id, m.id AS doctor_id, u.nombre, u.email, u.estado,
                    m.cedula_profesional, m.especialidad, m.telefono, u.created_at
             FROM usuarios u INNER JOIN medicos m ON m.usuario_id = u.id
             WHERE u.rol = 'medico' ORDER BY u.nombre, u.id"
        );

        return $statement->fetchAll();
    }

    public function patients(): array
    {
        $statement = $this->db->query(
            "SELECT u.id AS user_id, p.id AS patient_id, u.nombre, u.email, p.telefono, u.estado, u.created_at
             FROM usuarios u
             INNER JOIN pacientes p ON p.usuario_id = u.id
             WHERE u.rol = 'paciente'
             ORDER BY u.nombre, u.id"
        );

        return $statement->fetchAll();
    }

    public function createAdmin(string $name, string $email, string $password): void
    {
        $statement = $this->db->prepare(
            "INSERT INTO usuarios (nombre, email, password, rol, estado) VALUES (:nombre, :email, :password, 'admin', 'activo')"
        );
        $statement->execute([
            'nombre' => $name,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    public function createStoreAdministrator(string $name, string $email, string $password): int
    {
        $statement = $this->db->prepare(
            "INSERT INTO usuarios (nombre, email, password, rol, estado)
             VALUES (:nombre, :email, :password, 'admin_tienda', 'activo')"
        );
        $statement->execute([
            'nombre' => $name,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function setAccountStatus(int $userId, string $role, string $status): bool
    {
        if (!in_array($role, ['admin_tienda', 'medico', 'paciente'], true) ||
            !in_array($status, ['activo', 'inactivo'], true)) {
            return false;
        }

        $statement = $this->db->prepare(
            'UPDATE usuarios SET estado = :estado WHERE id = :id AND rol = :rol'
        );
        $statement->execute(['estado' => $status, 'id' => $userId, 'rol' => $role]);

        return $statement->rowCount() > 0;
    }

    /** Crea la cuenta y su perfil de paciente en una sola transacción. */
    public function createPatientAccount(string $name, string $email, string $password): int
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                "INSERT INTO usuarios (nombre, email, password, rol, estado)
                 VALUES (:nombre, :email, :password, 'paciente', 'activo')"
            );
            $statement->execute([
                'nombre' => $name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $userId = (int) $this->db->lastInsertId();

            $patient = $this->db->prepare('INSERT INTO pacientes (usuario_id) VALUES (:usuario_id)');
            $patient->execute(['usuario_id' => $userId]);

            $this->db->commit();

            return $userId;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $error;
        }
    }

    /** Crea una cuenta médica y su perfil profesional en una sola transacción. */
    public function createDoctorAccount(
        string $name,
        string $email,
        string $password,
        string $license,
        string $specialty,
        string $phone,
        ?string $photoUrl = null,
        string $office = '',
        string $bio = ''
    ): int {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                "INSERT INTO usuarios (nombre, email, password, rol, estado)
                 VALUES (:nombre, :email, :password, 'medico', 'activo')"
            );
            $statement->execute([
                'nombre' => $name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $userId = (int) $this->db->lastInsertId();

            $doctor = $this->db->prepare(
                'INSERT INTO medicos (usuario_id, cedula_profesional, especialidad, telefono, foto_url, consultorio, biografia)
                 VALUES (:usuario_id, :cedula, :especialidad, :telefono, :foto_url, :consultorio, :biografia)'
            );
            $doctor->execute([
                'usuario_id' => $userId,
                'cedula' => $license,
                'especialidad' => $specialty,
                'telefono' => $phone !== '' ? $phone : null,
                'foto_url' => $photoUrl,
                'consultorio' => $office !== '' ? $office : null,
                'biografia' => $bio !== '' ? $bio : null,
            ]);

            $this->db->commit();

            return $userId;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $error;
        }
    }
}
