CREATE DATABASE IF NOT EXISTS apuntes_escuela CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE apuntes_escuela;

CREATE TABLE usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(50) NOT NULL,
  apellido VARCHAR(50) NOT NULL,
  curso VARCHAR(20) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('alumno','admin') NOT NULL DEFAULT 'alumno',
  creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE materias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE apuntes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  materia_id INT NOT NULL,
  titulo VARCHAR(120) NOT NULL,
  descripcion VARCHAR(300) NOT NULL,
  anio TINYINT NOT NULL,
  archivo VARCHAR(120) NULL,
  enlace VARCHAR(255) NULL,
  oculto TINYINT(1) NOT NULL DEFAULT 0,
  creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (materia_id) REFERENCES materias(id),
  CHECK (archivo IS NOT NULL OR enlace IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE votos (
  usuario_id INT NOT NULL,
  apunte_id INT NOT NULL,
  creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, apunte_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (apunte_id) REFERENCES apuntes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE grupos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  creador_id INT NOT NULL,
  materia_id INT NOT NULL,
  tema VARCHAR(120) NOT NULL,
  fecha DATE NOT NULL,
  hora TIME NOT NULL,
  lugar VARCHAR(80) NOT NULL,
  cupo TINYINT NOT NULL,
  FOREIGN KEY (creador_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (materia_id) REFERENCES materias(id),
  CHECK (cupo >= 2)
) ENGINE=InnoDB;

CREATE TABLE inscripciones (
  grupo_id INT NOT NULL,
  usuario_id INT NOT NULL,
  PRIMARY KEY (grupo_id, usuario_id),
  FOREIGN KEY (grupo_id) REFERENCES grupos(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reportes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  apunte_id INT NOT NULL,
  usuario_id INT NOT NULL,
  motivo VARCHAR(200) NOT NULL,
  creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (apunte_id, usuario_id),
  FOREIGN KEY (apunte_id) REFERENCES apuntes(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO materias (nombre) VALUES
('Análisis Matemático'),('Física'),('Redes'),('Programación'),
('Sistemas Operativos'),('Base de Datos'),('Química'),('Inglés Técnico');
