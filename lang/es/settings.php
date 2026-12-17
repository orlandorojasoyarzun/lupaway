<?php

return [
    'title' => 'Ajustes',
    'profile' => [
        'title' => 'Perfil',
        'name' => 'Nombre',
        'email' => 'Correo electrónico',
        'current_password' => 'Contraseña actual',
        'current_password_hint' => 'Solo hace falta si cambias el correo electrónico.',
        'submit' => 'Guardar perfil',
        'saved' => 'Guardamos tu perfil.',
        'saved_email' => 'Guardamos tu perfil. Te enviamos un enlace a :email para confirmar el correo nuevo: hasta entonces no podrás proponer ni editar lugares.',
        'unverified' => 'Todavía no confirmaste :email. Abre el enlace que te enviamos para poder proponer y editar lugares.',
        'resend' => 'Enviar el enlace otra vez',
    ],
    'password' => [
        'title' => 'Contraseña',
        'old_password' => 'Contraseña actual',
        'new_password' => 'Contraseña nueva',
        'new_password_confirmation' => 'Repite la contraseña nueva',
        'submit' => 'Cambiar contraseña',
        'saved' => 'Cambiamos tu contraseña y cerramos tu sesión en los demás dispositivos.',
    ],
    'delete' => [
        'title' => 'Borrar mi cuenta',
        'warning' => 'Se borra tu cuenta y no se puede deshacer. Los lugares que propusiste no se borran: quedan publicados sin dueño, sin ninguna cuenta asociada.',
        'current_password' => 'Tu contraseña actual',
        'confirm' => 'Entiendo que mi cuenta se borrará y que no se puede deshacer',
        'submit' => 'Borrar mi cuenta',
        'deleted' => 'Tu cuenta fue borrada.',
        'last_admin' => 'Eres el único administrador: antes de borrar tu cuenta, da el rol de administrador a otra persona.',
    ],
];
