# Genera los diagramas del proyecto CaféTrace a partir de la estructura REAL
# de la base (la que crean las migraciones): ER completo, físico, flujo maestro
# y los 8 diagramas por módulo. Usa Graphviz (dot).
# Uso: python generar_diagramas.py <esquema_columnas.tsv> <esquema_fk.tsv> <esquema_indices.tsv> <carpeta_docs>
import html
import os
import re
import subprocess
import sys

COLS, FKS, IDX, DOCS = sys.argv[1:5]
DOT = r'C:\Program Files\Graphviz\bin\dot.exe'
FECHA = '02/12/2026'

# ---------------------------------------------------------------- esquema
TABLAS = ['usuario', 'productor', 'parcela', 'cosecha', 'condicionclimatica', 'observacion', 'diagnostico',
          'alerta', 'controlcalidad', 'etapaprocesamiento', 'inventario', 'verificacion', 'reclamo',
          'exportacion', 'envio', 'auditoria', 'configuracion', 'variedad_cafe', 'personal_access_tokens']
JSON_COLS = {('parcela', 'poligono'), ('auditoria', 'datos')}

columnas = {}
for linea in open(COLS, encoding='utf-8'):
    t, c, tipo, nulo, clave, _ = linea.rstrip('\n').split('\t')
    columnas.setdefault(t, []).append({'nombre': c, 'tipo': tipo, 'nulo': nulo == 'YES', 'clave': clave})

fks = []
for linea in open(FKS, encoding='utf-8'):
    t, c, rt, rc = linea.rstrip('\n').split('\t')
    fks.append((t, c, rt, rc))
fk_cols = {(t, c) for t, c, _, _ in fks}

unicos = set()
for linea in open(IDX, encoding='utf-8'):
    t, nombre, cols, no_unico = linea.rstrip('\n').split('\t')
    if no_unico == '0' and nombre != 'PRIMARY' and ',' not in cols:
        unicos.add((t, cols))

faltan = [t for t in TABLAS if t not in columnas]
assert not faltan, f'faltan tablas en el esquema: {faltan}'


def tipo_corto(t, c, tipo):
    if (t, c) in JSON_COLS:
        return 'JSON'
    tipo = tipo.replace(' unsigned', ' UNSIGNED')
    m = re.match(r"enum\((.*)\)", tipo)
    if m:
        valores = [v.strip("'") for v in m.group(1).split(',')]
        return 'ENUM(' + ', '.join(valores) + ')'
    tipo = re.sub(r'^int\(11\)', 'INT', tipo)
    tipo = re.sub(r'^bigint\(20\)', 'BIGINT', tipo)
    tipo = re.sub(r'^tinyint\(1\)', 'BOOLEAN', tipo)
    return tipo.upper()


def render(nombre, dot_src, dpi=150):
    ruta_dot = os.path.join(os.path.dirname(__file__), nombre + '.dot')
    open(ruta_dot, 'w', encoding='utf-8').write(dot_src)
    salida = os.path.join(DOCS, nombre + '.png')
    subprocess.run([DOT, '-Tpng', f'-Gdpi={dpi}', '-o', salida, ruta_dot], check=True)
    print('ok', salida)


e = html.escape

# ---------------------------------------------------------------- 1) físico
MODULOS_FISICO = [
    ('Usuarios y seguridad', '#e8eaf6', '#283593', ['usuario', 'personal_access_tokens', 'auditoria', 'configuracion']),
    ('Producción', '#e8f5e9', '#1b5e20', ['productor', 'parcela', 'cosecha', 'variedad_cafe']),
    ('Monitoreo', '#e3f2fd', '#0d47a1', ['condicionclimatica', 'observacion']),
    ('Calidad', '#fff3e0', '#e65100', ['diagnostico', 'alerta', 'controlcalidad']),
    ('Procesamiento', '#efebe9', '#4e342e', ['etapaprocesamiento']),
    ('Inventario', '#f3e5f5', '#6a1b9a', ['inventario']),
    ('Verificación', '#fffde7', '#f57f17', ['verificacion']),
    ('Exportación', '#fce4ec', '#ad1457', ['exportacion', 'envio', 'reclamo']),
]


def tabla_fisica(t):
    filas = [f'<TR><TD COLSPAN="3" BGCOLOR="#d6d6d6"><B>{e(t)}</B></TD></TR>']
    for col in columnas[t]:
        claves = []
        if col['clave'] == 'PRI':
            claves.append('PK')
        if (t, col['nombre']) in fk_cols:
            claves.append('FK')
        if (t, col['nombre']) in unicos:
            claves.append('UQ')
        nombre = e(col['nombre'])
        if 'PK' in claves:
            nombre = f'<U>{nombre}</U>'
        tipo = e(tipo_corto(t, col['nombre'], col['tipo']))
        if len(tipo) > 46:
            tipo = tipo[:44] + '…)'
        nulo = '' if not col['nulo'] else ' <FONT COLOR="#888888">NULL</FONT>'
        marca = f'<B><FONT COLOR="#1f4e8c">{" ".join(claves)}</FONT></B>' if claves else ' '
        filas.append(
            f'<TR><TD ALIGN="LEFT" PORT="{e(col["nombre"])}">{nombre}</TD>'
            f'<TD ALIGN="LEFT"><FONT COLOR="#444444">{tipo}</FONT>{nulo}</TD>'
            f'<TD ALIGN="LEFT">{marca}</TD></TR>')
    return (f'  "{t}" [label=<<TABLE BORDER="1" CELLBORDER="0" CELLSPACING="0" CELLPADDING="3" BGCOLOR="white">'
            + ''.join(filas) + '</TABLE>>];\n')


src = ['digraph G {\n',
       f'  graph [rankdir=LR, splines=true, nodesep=0.45, ranksep=1.1, fontname="Arial", fontsize=30, labelloc=t,\n'
       f'         label=<<FONT COLOR="#1f4e8c"><B>DIAGRAMA FÍSICO DE BASE DE DATOS</B></FONT><BR/>'
       f'<FONT POINT-SIZE="16">MySQL · generado de las migraciones del repositorio (backend/database/migrations) · {FECHA}</FONT><BR/>'
       f'<FONT POINT-SIZE="13">PK = llave primaria · FK = llave foránea · UQ = único · NULL = puede quedar vacío · '
       f'pata de gallo = lado "muchos" · línea punteada = relación sin llave foránea</FONT>>, pad=0.4];\n',
       '  node [shape=plaintext, fontname="Arial", fontsize=11];\n',
       '  edge [color="#555555", penwidth=1.2, fontname="Arial", fontsize=11];\n']
for nombre, fondo, color, tablas in MODULOS_FISICO:
    src.append(f'  subgraph "cluster_{nombre}" {{ label=<<B>{e(nombre)}</B>>; fontcolor="{color}"; fontsize=18; '
               f'style="rounded,filled"; fillcolor="{fondo}"; color="{color}";\n')
    for t in tablas:
        src.append('  ' + tabla_fisica(t))
    src.append('  }\n')
for t, c, rt, rc in fks:
    uno_a_uno = (t, c) in unicos
    cola = 'teetee' if uno_a_uno else 'crow'
    etiqueta = '1' if uno_a_uno else 'N'
    src.append(f'  "{t}":"{c}" -> "{rt}":"{rc}" [dir=both, arrowtail={cola}, arrowhead=teetee, '
               f'taillabel="{etiqueta}", headlabel="1"];\n')
# relaciones que no son llaves foraneas (se explican en la leyenda)
src.append('  "personal_access_tokens":"tokenable_id" -> "usuario":"id" [dir=both, arrowtail=crow, arrowhead=teetee, '
           'style=dashed, label="sesiones (Sanctum)"];\n')
src.append('  "cosecha":"variedad_cafe" -> "variedad_cafe":"nombre" [style=dashed, arrowhead=none, '
           'label="elige de la lista"];\n')
src.append('}\n')
render('Diagrama_BD_Fisico', ''.join(src), dpi=110)

# ---------------------------------------------------------------- 2) ER (Chen) y módulos
NOMBRES = {
    'usuario': 'Usuario', 'productor': 'Productor', 'parcela': 'Parcela', 'cosecha': 'Cosecha (lote)',
    'condicionclimatica': 'CondicionClimatica', 'observacion': 'Observacion', 'diagnostico': 'Diagnostico',
    'alerta': 'Alerta', 'controlcalidad': 'ControlCalidad', 'etapaprocesamiento': 'EtapaProcesamiento',
    'inventario': 'Inventario', 'verificacion': 'Verificacion', 'reclamo': 'Reclamo',
    'exportacion': 'Exportacion', 'envio': 'Envio (etapa del viaje)', 'auditoria': 'Auditoria',
    'configuracion': 'Configuracion', 'variedad_cafe': 'VariedadCafe (catálogo)',
}

# (entidad 1, entidad 2, verbo, cardinalidad 1, cardinalidad 2, punteada)
RELACIONES = [
    ('usuario', 'productor', 'Es', '1', '1', False),
    ('productor', 'parcela', 'Posee', '1', 'N', False),
    ('parcela', 'cosecha', 'Registra', '1', 'N', False),
    ('parcela', 'observacion', 'Registra_Obs', '1', 'N', False),
    ('parcela', 'condicionclimatica', 'Recibe_Clima', '1', 'N', False),
    ('parcela', 'diagnostico', 'Diagnostica', '1', 'N', False),
    ('diagnostico', 'alerta', 'Genera', '1', 'N', False),
    ('productor', 'alerta', 'Recibe_Alerta', '1', 'N', False),
    ('inventario', 'alerta', 'Avisa_Stock', '1', 'N', False),
    ('parcela', 'alerta', 'Avisa_Suelo', '1', 'N', False),
    ('usuario', 'parcela', 'Define_Suelo', '1', 'N', False),
    ('cosecha', 'etapaprocesamiento', 'Pasa_Por', '1', 'N', False),
    ('cosecha', 'controlcalidad', 'Evalua', '1', 'N', False),
    ('cosecha', 'inventario', 'Tiene', '1', '1', False),
    ('cosecha', 'verificacion', 'Requiere', '1', 'N', False),
    ('usuario', 'verificacion', 'Verifica', '1', 'N', False),
    ('cosecha', 'exportacion', 'Se_Exporta', '1', '1', False),
    ('cosecha', 'envio', 'Viaja', '1', 'N', False),
    ('cosecha', 'reclamo', 'Origina', '1', 'N', False),
    ('usuario', 'auditoria', 'Realiza', '1', 'N', False),
    ('usuario', 'auditoria', 'Afecta', '1', 'N', False),
    ('variedad_cafe', 'cosecha', 'Clasifica', '1', 'N', True),
    ('comprador', 'cosecha', 'Escanea_QR', 'N', '1', True),
    ('comprador', 'reclamo', 'Presenta', '1', 'N', True),
]


def atributos(t):
    lineas = []
    for col in columnas[t]:
        n = col['nombre']
        if n == 'updated_at':
            continue
        texto = e(n)
        if col['clave'] == 'PRI':
            texto = f'<U>{texto}</U> (PK)'
        elif (t, n) in fk_cols:
            texto += ' (FK)'
        if (t, n) in unicos:
            texto += ' (UNIQUE)'
        m = re.match(r"enum\((.*)\)", col['tipo'])
        if m:
            valores = '/'.join(v.strip("'") for v in m.group(1).split(','))
            texto += f' <FONT COLOR="#666666">({e(valores)})</FONT>'
        if (t, n) in JSON_COLS:
            texto += ' <FONT COLOR="#666666">(JSON)</FONT>'
        lineas.append(f'<TR><TD ALIGN="LEFT">- {texto}</TD></TR>')
    return lineas


def entidad(t, completa=True, borde='black', estilo='solid', solo=None):
    if t == 'comprador':
        return ('  "comprador" [shape=box, style="dashed,rounded", color="#666666", fontname="Arial", fontsize=12, '
                'label="COMPRADOR\\n(sin cuenta en el sistema)"];\n')
    filas = [f'<TR><TD ALIGN="LEFT"><B>{e(NOMBRES[t])}</B></TD></TR>']
    if completa:
        filas += atributos(t)
    elif solo:
        pk = columnas[t][0]['nombre']
        filas.append(f'<TR><TD ALIGN="LEFT">- <U>{e(pk)}</U> (PK)</TD></TR>')
        for c in solo:
            marca = ' (FK)' if (t, c) in fk_cols else ''
            filas.append(f'<TR><TD ALIGN="LEFT">- {e(c)}{marca}</TD></TR>')
        filas.append('<TR><TD ALIGN="LEFT"><FONT COLOR="#888888" POINT-SIZE="10">(de otro módulo: lo que llena el verificador)</FONT></TD></TR>')
    else:
        pk = columnas[t][0]['nombre']
        filas.append(f'<TR><TD ALIGN="LEFT">- <U>{e(pk)}</U> (PK)</TD></TR>')
        filas.append('<TR><TD ALIGN="LEFT"><FONT COLOR="#888888" POINT-SIZE="10">(de otro módulo)</FONT></TD></TR>')
    linea = ' STYLE="DASHED"' if estilo == 'dashed' else ''
    return (f'  "{t}" [shape=plaintext, fontname="Arial", fontsize=11, label=<<TABLE BORDER="1"{linea} CELLBORDER="0" '
            f'CELLSPACING="0" CELLPADDING="2" BGCOLOR="white" COLOR="{borde}">' + ''.join(filas) + '</TABLE>>];\n')


def relaciones_dot(rels, prefijo):
    out = []
    for i, (a, b, verbo, ca, cb, punteada) in enumerate(rels):
        r = f'{prefijo}_r{i}'
        estilo = 'dashed' if punteada else 'solid'
        out.append(f'  "{r}" [shape=diamond, style=filled, fillcolor=white, fontname="Arial", fontsize=11, '
                   f'label="{verbo}", height=0.5];\n')
        out.append(f'  "{a}" -> "{r}" [arrowhead=none, style={estilo}, label="{ca}", fontname="Arial", fontsize=11];\n')
        out.append(f'  "{r}" -> "{b}" [arrowhead=none, style={estilo}, label="{cb}", fontname="Arial", fontsize=11];\n')
    return out


NOTA_QR = ('  "nota_qr" [shape=note, style=filled, fillcolor="#fffbe6", fontname="Arial", fontsize=11, '
           'label="El código QR y el certificado PDF del lote\\nNO se guardan en tablas: se generan al momento\\n'
           'desde cosecha.codigo_trazabilidad\\n(página pública /trazabilidad/{código})."];\n')

# ER completo
src = ['digraph ER {\n',
       f'  graph [rankdir=TB, splines=true, nodesep=0.35, ranksep=0.7, fontname="Arial", fontsize=28, labelloc=t, pad=0.4,\n'
       f'         label=<<FONT COLOR="#1f4e8c"><B>DIAGRAMA ENTIDAD-RELACIÓN COMPLETO</B></FONT><BR/>'
       f'<FONT POINT-SIZE="15">CaféTrace Bolivia · según la base real del sistema · {FECHA} · línea punteada = relación sin llave foránea'
       f' · 1:1 de Usuario-Productor y Cosecha-Inventario lo controla el sistema</FONT>>];\n',
       '  edge [color="#333333"];\n']
for t in NOMBRES:
    src.append(entidad(t))
src.append(entidad('comprador'))
src += relaciones_dot(RELACIONES, 'er')
src.append(NOTA_QR)
src.append('  "nota_qr" -> "cosecha" [style=dotted, arrowhead=none, color="#999999"];\n')
src.append('}\n')
render('Diagrama_ER_Completo', ''.join(src), dpi=110)

# Módulos
MODULOS = [
    ('Modulo_Transversal', 'MÓDULO TRANSVERSAL - USUARIOS, SEGURIDAD Y AUDITORÍA', '#e8eaf6', '#283593',
     ['usuario', 'auditoria', 'configuracion', 'variedad_cafe'], ['productor', 'cosecha']),
    ('Modulo_Produccion', 'MÓDULO 1 - PRODUCCIÓN', '#e8f5e9', '#1b5e20',
     ['productor', 'parcela', 'cosecha', 'variedad_cafe'], ['usuario', 'inventario']),
    ('Modulo_Monitoreo', 'MÓDULO 2 - MONITOREO', '#e3f2fd', '#0d47a1',
     ['condicionclimatica', 'observacion'], ['parcela']),
    ('Modulo_Calidad', 'MÓDULO 3 - CALIDAD', '#fff3e0', '#e65100',
     ['diagnostico', 'alerta', 'controlcalidad'], ['parcela', 'productor', 'cosecha', 'inventario']),
    ('Modulo_Procesamiento', 'MÓDULO 4 - PROCESAMIENTO', '#efebe9', '#4e342e',
     ['etapaprocesamiento'], ['cosecha']),
    ('Modulo_Inventario', 'MÓDULO 5 - INVENTARIO', '#f3e5f5', '#6a1b9a',
     ['inventario', 'alerta'], ['cosecha', 'productor']),
    ('Modulo_Verificacion', 'MÓDULO 6 - VERIFICACIÓN', '#fffde7', '#f57f17',
     ['verificacion'], ['cosecha', 'usuario', ('parcela', ['ph_suelo', 'humedad_suelo', 'fertilidad', 'verificador_id'])]),
    ('Modulo_Exportacion', 'MÓDULO 7 - EXPORTACIÓN Y TRAZABILIDAD PÚBLICA', '#fce4ec', '#ad1457',
     ['exportacion', 'envio', 'reclamo'], ['cosecha', 'comprador']),
]
for archivo, titulo, fondo, color, propias, contexto in MODULOS:
    nombres_ctx = [c[0] if isinstance(c, tuple) else c for c in contexto]
    presentes = set(propias) | set(nombres_ctx)
    rels = [r for r in RELACIONES if r[0] in presentes and r[1] in presentes
            and (r[0] in propias or r[1] in propias
                 or (archivo == 'Modulo_Verificacion' and r[2] == 'Define_Suelo'))]
    # en Verificacion, la parcela entra por "Define_Suelo"
    src = ['digraph M {\n',
           f'  graph [rankdir=TB, splines=true, nodesep=0.5, ranksep=0.7, bgcolor="{fondo}", fontname="Arial", fontsize=24, '
           f'labelloc=t, pad=0.4, label=<<FONT COLOR="{color}"><B>{e(titulo)}</B></FONT><BR/>'
           f'<FONT POINT-SIZE="12">según la base real del sistema · {FECHA} · recuadro punteado = entidad de otro módulo</FONT>>];\n',
           '  edge [color="#333333"];\n']
    for t in propias:
        src.append(entidad(t))
    for t in contexto:
        if isinstance(t, tuple):
            src.append(entidad(t[0], completa=False, borde='#777777', estilo='dashed', solo=t[1]))
        else:
            src.append(entidad(t, completa=False, borde='#777777', estilo='dashed') if t != 'comprador' else entidad(t))
    src += relaciones_dot(rels, archivo)
    if archivo == 'Modulo_Exportacion':
        src.append(NOTA_QR)
        src.append('  "nota_qr" -> "cosecha" [style=dotted, arrowhead=none, color="#999999"];\n')
    src.append('}\n')
    render(os.path.join('imagenes_diagramas', archivo), ''.join(src), dpi=120)

# ---------------------------------------------------------------- 3) flujo maestro
P, V, A, C, X = '#cfe2f3', '#fff2cc', '#f4cccc', '#fce5cd', '#d9ead3'   # productor, verificador, admin, comprador, sistema
nodos = [
    ('inicio', 'INICIO', 'ellipse', '#d9d9d9'),
    ('registro', 'Productor se registra\n(datos, CI, celular)', 'box', P),
    ('aprueba', '¿Administrador\naprueba la cuenta?', 'diamond', A),
    ('rechazo', 'Cuenta rechazada\n(no puede entrar)', 'box', A),
    ('login', 'Productor inicia sesión\n(correo y contraseña o Google)', 'box', P),
    ('parcela', 'Registrar parcela\n(mapa satelital, GPS y borde)', 'box', P),
    ('cosecha', 'Registrar cosecha: el sistema crea el lote,\nsu código de trazabilidad, su QR y su inventario', 'box', X),
    ('clima', 'Consultar clima (Open-Meteo)\ny anotar observaciones con foto', 'box', X),
    ('foto', 'Subir foto de la hoja', 'box', P),
    ('ia', 'Analizar la foto con IA\n(roya, otras plagas o sana)', 'box', X),
    ('plaga', '¿Se detecta\nplaga o enfermedad?', 'diamond', X),
    ('alerta', 'Alerta automática\n(campana de notificaciones)', 'box', X),
    ('etapas', 'Registrar las 7 etapas del beneficio\n(despulpado ... embalaje) con fecha,\nduración y responsable', 'box', P),
    ('calidad', 'Registrar control de calidad\n(humedad, defectos, clasificación)', 'box', P),
    ('solicita', 'Solicitar verificación del lote', 'box', P),
    ('revisa', 'Verificador revisa origen (mapa),\nprocesamiento, calidad y suelo', 'box', V),
    ('conforme', '¿Lote\nconforme?', 'diamond', V),
    ('observado', 'Observado: anota qué corregir\n(aviso al productor)', 'box', V),
    ('rechazado', 'Rechazado', 'box', V),
    ('verificado', 'Verificado', 'box', V),
    ('autoriza', 'Administrador autoriza la exportación\n(país, ciudad, comprador, transporte)', 'box', A),
    ('envio', 'Registrar etapas del envío\n(lugar con GPS o mapa, transbordos)', 'box', A),
    ('escanea', 'Comprador escanea el QR (sin cuenta)', 'box', C),
    ('historial', 'Ve historial completo (ES/EN): origen en el mapa,\nprocesamiento, calidad, ruta del envío\ny certificado PDF', 'box', C),
    ('contacta', '¿Desea\ncontactar?', 'diamond', C),
    ('whatsapp', 'Abrir WhatsApp\ncon el productor', 'box', C),
    ('reclamo', '¿Hay reclamo?', 'diamond', C),
    ('registra', 'Registrar reclamo\ncon el código del lote', 'box', C),
    ('atiende', 'Administrador atiende el reclamo\n(aviso en la campana)', 'box', A),
    ('fin', 'FIN', 'ellipse', '#d9d9d9'),
    ('auditoria', 'Todo queda registrado en\nAuditoría y en el Archivo\n(Excel, PDF, copia de seguridad)', 'note', '#eeeeee'),
]
aristas = [
    ('inicio', 'registro', ''), ('registro', 'aprueba', ''), ('aprueba', 'rechazo', 'no'), ('rechazo', 'fin', ''),
    ('aprueba', 'login', 'sí'), ('login', 'parcela', ''), ('parcela', 'cosecha', ''), ('cosecha', 'clima', ''),
    ('clima', 'foto', ''), ('foto', 'ia', ''), ('ia', 'plaga', ''), ('plaga', 'alerta', 'sí'),
    ('plaga', 'etapas', 'no'), ('alerta', 'etapas', ''), ('etapas', 'calidad', ''), ('calidad', 'solicita', ''),
    ('solicita', 'revisa', ''), ('revisa', 'conforme', ''), ('conforme', 'verificado', 'sí'),
    ('conforme', 'observado', 'falta algo'), ('conforme', 'rechazado', 'no'), ('rechazado', 'fin', ''),
    ('verificado', 'autoriza', ''), ('autoriza', 'envio', ''), ('envio', 'escanea', ''),
    ('escanea', 'historial', ''), ('historial', 'contacta', ''), ('contacta', 'whatsapp', 'sí'),
    ('contacta', 'reclamo', 'no'), ('whatsapp', 'reclamo', ''), ('reclamo', 'registra', 'sí'),
    ('reclamo', 'fin', 'no'), ('registra', 'atiende', ''), ('atiende', 'fin', ''),
]
src = ['digraph F {\n',
       f'  graph [rankdir=TB, splines=true, nodesep=0.45, ranksep=0.42, fontname="Arial", fontsize=22, labelloc=t, pad=0.4,\n'
       f'         label=<<B>DIAGRAMA DE FLUJO MAESTRO</B><BR/><FONT POINT-SIZE="12">CaféTrace Bolivia · {FECHA}</FONT><BR/>'
       f'<FONT POINT-SIZE="11">Azul: productor · Amarillo: verificador · Rojo: administrador · Naranja: comprador · Verde: lo hace el sistema</FONT>>];\n',
       '  node [fontname="Arial", fontsize=11, style=filled, color="#333333"];\n',
       '  edge [fontname="Arial", fontsize=10, color="#333333"];\n']
for n, texto, forma, color in nodos:
    extra = ', margin="0.15,0.06"' if forma == 'box' else ''
    src.append(f'  "{n}" [label="{texto}", shape={forma}, fillcolor="{color}"{extra}];\n')
for a, b, etiqueta in aristas:
    src.append(f'  "{a}" -> "{b}" [label="{etiqueta}"];\n')
src.append('  "observado" -> "etapas" [style=dashed, label="corrige y vuelve a pedir", constraint=false];\n')
src.append('  "auditoria" -> "autoriza" [style=dotted, arrowhead=none, color="#999999", constraint=false];\n')
src.append('  { rank=same; "rechazo"; "login"; }\n')
src.append('}\n')
render('Diagrama_Flujo_Maestro', ''.join(src), dpi=130)
