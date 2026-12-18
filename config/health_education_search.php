<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sinónimos y síntomas en salud (español)
    |--------------------------------------------------------------------------
    | Cada clave representa un término o síntoma cotidiano que buscan los
    | pacientes y se expande hacia términos clínicos/editoriales equivalentes.
    */
    'synonyms' => [
        'azucar' => ['glucosa', 'diabetes', 'hemoglobina glucosilada'],
        'azucar alta' => ['glucosa', 'diabetes', 'hemoglobina glucosilada'],
        'azucar en sangre' => ['glucosa', 'diabetes', 'hemoglobina glucosilada'],
        'presion' => ['hipertensión', 'cardiovascular', 'presión arterial'],
        'presion alta' => ['hipertensión', 'cardiovascular', 'presión arterial'],
        'presion arterial' => ['hipertensión', 'cardiovascular'],
        'embarazo' => ['prenatal', 'gestación', 'ácido fólico'],
        'embarazada' => ['prenatal', 'gestación', 'ácido fólico'],
        'colesterol' => ['perfil lipídico', 'triglicéridos', 'lípidos'],
        'grasas' => ['perfil lipídico', 'triglicéridos', 'colesterol', 'lípidos'],
        'grasas en sangre' => ['perfil lipídico', 'triglicéridos', 'colesterol'],
        'analisis de sangre' => ['biometría hemática', 'química sanguínea', 'laboratorio', 'ayuno'],
        'examen de sangre' => ['biometría hemática', 'química sanguínea', 'laboratorio', 'ayuno'],
        'estudios' => ['biometría hemática', 'química sanguínea', 'laboratorio', 'ayuno'],
        'analisis' => ['biometría hemática', 'química sanguínea', 'laboratorio', 'ayuno'],
        'cansancio' => ['fatiga', 'anemia', 'tiroides', 'hierro', 'vitamina d'],
        'sueno' => ['fatiga', 'descanso', 'insomnio', 'salud mental'],
        'insomnio' => ['sueño', 'descanso', 'ansiedad', 'salud mental'],
        'estres' => ['ansiedad', 'salud mental', 'sueño', 'descanso'],
        'nervios' => ['ansiedad', 'salud mental', 'estrés', 'descanso'],
        'corazon' => ['cardiovascular', 'hipertensión', 'colesterol'],
        'peso' => ['nutrición', 'metabolismo', 'glucosa'],
        'dieta' => ['nutrición', 'metabolismo', 'glucosa'],
        'rinon' => ['renal', 'química sanguínea', 'hidratación'],
        'rinones' => ['renal', 'química sanguínea', 'hidratación'],
        'higado' => ['hepático', 'perfil hepático'],
        'tiroides' => ['perfil tiroideo', 'metabolismo', 'fatiga'],
        'vacunas' => ['prevención', 'inmunidad', 'chequeo'],
        'defensas' => ['prevención', 'inmunidad', 'vitamina d'],
        'chequeo' => ['prevención', 'estudios de laboratorio', 'biometría hemática'],
        'checkup' => ['prevención', 'estudios de laboratorio', 'biometría hemática'],
        'check up' => ['prevención', 'estudios de laboratorio', 'biometría hemática'],
        'preventivo' => ['prevención', 'estudios de laboratorio', 'biometría hemática'],
        'anemia' => ['hierro', 'biometría hemática', 'fatiga'],
        'ayuno' => ['química sanguínea', 'laboratorio', 'glucosa'],
        'dolor de cabeza' => ['migraña', 'estrés', 'hipertensión'],
    ],

    'fallback_popular_queries' => [
        'ayuno',
        'glucosa',
        'colesterol',
        'hipertensión',
        'biometría hemática',
    ],

    'suggestions_articles_limit' => 5,
    'suggestions_topics_limit' => 4,
    'popular_queries_limit' => 5,
];
