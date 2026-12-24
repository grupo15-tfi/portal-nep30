<?php

/**
 * #175: mensajes de subida de archivos en español.
 * Livewire los usa cuando el archivo no llega al servidor o supera el límite, antes de
 * que corran las reglas de cada pantalla (que ya tienen sus propios mensajes).
 * Son generales porque el límite cambia: 10 MB en tareas y entregas, 2 MB en imágenes.
 */
return [
    'uploaded' => 'No se pudo subir el archivo. Revisá el formato y el tamaño máximo que se indican junto al campo, y probá de nuevo.',

    'max' => [
        'file' => 'El archivo es demasiado pesado. Revisá el tamaño máximo que se indica junto al campo.',
    ],
];
