SELECT
    a.codigo AS ra,
    a.nome AS aluno,
    qm.numero_questao,
    resp_q.letra_marcada,
    qm.gabarito,
    qm.dificuldade,
    c.codigo AS cod_competencia,
    c.descricao AS competencia,
    h.codigo AS cod_habilidade,
    h.descricao AS habilidade,
    h.recomendacao_estudo,
    qd.diagnostico_erro,
    qd.intervencao
FROM respostas_letras rl
INNER JOIN alunos a
    ON TRIM(CAST(a.codigo AS CHAR)) = TRIM(CAST(rl.RA AS CHAR))
INNER JOIN (
    SELECT ID,
           1 AS numero_questao, UPPER(TRIM(Q1)) AS letra_marcada FROM respostas_letras WHERE Q1 IS NOT NULL AND TRIM(Q1) <> ''
    UNION ALL
    SELECT ID,
           2 AS numero_questao, UPPER(TRIM(Q2)) AS letra_marcada FROM respostas_letras WHERE Q2 IS NOT NULL AND TRIM(Q2) <> ''
    UNION ALL
    SELECT ID,
           3 AS numero_questao, UPPER(TRIM(Q3)) AS letra_marcada FROM respostas_letras WHERE Q3 IS NOT NULL AND TRIM(Q3) <> ''
    -- Siga o mesmo padrão para as demais questões Q4..Q100 conforme a prova
) resp_q ON resp_q.ID = rl.ID
INNER JOIN prova_questoes_matriz qm
    ON qm.prova = rl.prova
   AND CAST(qm.serie AS CHAR) = CAST(rl.SERIE AS CHAR)
   AND CAST(qm.cor AS CHAR) = CAST(rl.COR AS CHAR)
   AND CAST(qm.lingua AS CHAR) = CAST(rl.LINGUA AS CHAR)
   AND qm.numero_questao = resp_q.numero_questao
INNER JOIN habilidades h
    ON h.id = qm.habilidade_id
INNER JOIN competencias c
    ON c.id = h.competencia_id
LEFT JOIN questao_distratores qd
    ON qd.questao_matriz_id = qm.id
   AND qd.alternativa = resp_q.letra_marcada
WHERE rl.RA = '20260145'
  AND rl.prova = 15
  AND resp_q.letra_marcada <> UPPER(TRIM(qm.gabarito))
ORDER BY qm.numero_questao ASC;