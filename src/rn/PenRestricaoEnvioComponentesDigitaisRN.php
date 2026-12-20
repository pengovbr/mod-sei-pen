<?php

require_once DIR_SEI_WEB . '/SEI.php';

/**
 * Description of PenUnidadeEnvioRN
 */
class PenRestricaoEnvioComponentesDigitaisRN extends InfraRN
{
  public function possuiMapeamentoEnvioParcialAtivoMultiplosOrgaos($numIdEstrutura, $numIdUnidadePen, $strSinMultiplosOrgaos = null)
    {
    if (InfraString::isBolVazia($numIdEstrutura) || InfraString::isBolVazia($numIdUnidadePen)) {
      return false;
    }

      $objDTO = new PenRestricaoEnvioComponentesDigitaisDTO();
      $objDTO->setNumIdEstrutura($numIdEstrutura);
      $objDTO->setNumIdUnidadePen($numIdUnidadePen);
    if (!InfraString::isBolVazia($strSinMultiplosOrgaos)) {
        $objDTO->setStrSinMultiplosOrgaos($strSinMultiplosOrgaos);
    }

      return $this->contar($objDTO) > 0;
  }

  /**
   * Conta os processos abertos (envio aberto e sincronizado) ja tramitados com o destino mapeado
   * (repositorio + unidade do PEN). Usado para avisar, antes de excluir o mapeamento ou desabilitar o
   * envio aberto, que os novos envios para o destino passarao a ser feitos de forma fechada.
   *
   * @param  int|string $numIdRepositorio Repositorio de estruturas do destino
   * @param  int|string $numIdUnidadePen  Unidade do PEN (estrutura) de destino
   * @return int
   */
  public function contarProcessosAbertosDestino($numIdRepositorio, $numIdUnidadePen)
  {
    $arrContagem = $this->contarProcessosAbertosPorDestino(
        [['repositorio' => $numIdRepositorio, 'unidade' => $numIdUnidadePen]]
    );

    return $arrContagem[self::montarChaveDestino($numIdRepositorio, $numIdUnidadePen)] ?? 0;
  }

  /**
   * Conta, para cada destino informado, os processos abertos (envio aberto e sincronizado) ja
   * tramitados com aquele destino. A contagem de todos os destinos e feita junto, em um numero fixo de
   * consultas, para que a listagem de mapeamentos nao faca uma varredura de tramites por linha exibida.
   *
   * Nao filtra pelo ultimo tramite de envio: no modo aberto e sincronizado o mesmo processo fica aberto
   * em varios destinos ao mesmo tempo, com um NRE por destino (ver
   * ExpedirProcedimentoRN::buscarNRETramitadoAnteriormenteConcluido), entao considerar apenas o envio
   * mais recente deixaria sem aviso justamente os demais destinos ainda abertos (#1315).
   *
   * @param  array $arrDestinos Destinos no formato ['repositorio' => int, 'unidade' => int]
   * @return array Mapa 'repositorio:unidade' => quantidade de processos abertos
   */
  public function contarProcessosAbertosPorDestino(array $arrDestinos)
  {
    $arrContagem = [];
    $arrIdRepositorio = [];
    $arrIdUnidadePen = [];
    foreach ($arrDestinos as $arrDestino) {
      $numIdRepositorio = $arrDestino['repositorio'] ?? null;
      $numIdUnidadePen = $arrDestino['unidade'] ?? null;
      if (InfraString::isBolVazia($numIdRepositorio) || InfraString::isBolVazia($numIdUnidadePen)) {
        continue;
      }

      $arrContagem[self::montarChaveDestino($numIdRepositorio, $numIdUnidadePen)] = 0;
      $arrIdRepositorio[(int) $numIdRepositorio] = (int) $numIdRepositorio;
      $arrIdUnidadePen[(int) $numIdUnidadePen] = (int) $numIdUnidadePen;
    }

    if (empty($arrContagem)) {
      return $arrContagem;
    }

    // 1) Processos com tramite de envio para os destinos informados
    $arrIdProcedimentoPorDestino = $this->listarProcessosTramitadosPorDestino(
        array_values($arrIdRepositorio),
        array_values($arrIdUnidadePen),
        $arrContagem
    );

    // 2) Dentre eles, os enviados no modo aberto e sincronizado (multiplos orgaos)
    $arrIdProcedimento = [];
    foreach ($arrIdProcedimentoPorDestino as $arrIdProcedimentoDestino) {
      $arrIdProcedimento += $arrIdProcedimentoDestino;
    }

    $arrIdProcedimentoAberto = $this->listarProcessosEnviadosAbertos(array_keys($arrIdProcedimento));

    foreach ($arrIdProcedimentoPorDestino as $strChaveDestino => $arrIdProcedimentoDestino) {
      $arrContagem[$strChaveDestino] = count(
          array_intersect_key($arrIdProcedimentoDestino, $arrIdProcedimentoAberto)
      );
    }

    return $arrContagem;
  }

  /**
   * Chave que identifica o destino de um envio (repositorio de estruturas + unidade do PEN)
   *
   * @param  int|string $numIdRepositorio Repositorio de estruturas do destino
   * @param  int|string $numIdUnidadePen  Unidade do PEN (estrutura) de destino
   * @return string
   */
  public static function montarChaveDestino($numIdRepositorio, $numIdUnidadePen)
  {
    return ((int) $numIdRepositorio) . ':' . ((int) $numIdUnidadePen);
  }

  /**
   * Processos com tramite de envio para cada um dos destinos informados.
   *
   * O banco e consultado com o conjunto de repositorios e o conjunto de unidades (produto cartesiano
   * dos destinos), em consulta unica; o par exato de cada tramite e conferido em memoria, descartando
   * as combinacoes que nao correspondem a nenhum destino informado.
   *
   * @param  array $arrIdRepositorio   Repositorios dos destinos
   * @param  array $arrIdUnidadePen    Unidades (estruturas) dos destinos
   * @param  array $arrDestinosValidos Mapa com as chaves dos destinos informados
   * @return array Mapa 'repositorio:unidade' => [idProcedimento => true]
   */
  private function listarProcessosTramitadosPorDestino(
      array $arrIdRepositorio,
      array $arrIdUnidadePen,
      array $arrDestinosValidos
  ) {
    $objTramiteDTO = new TramiteDTO();
    $objTramiteDTO->setDistinct(true);
    $objTramiteDTO->retNumIdProcedimento();
    $objTramiteDTO->retNumIdRepositorioDestino();
    $objTramiteDTO->retNumIdEstruturaDestino();
    $objTramiteDTO->setNumIdRepositorioDestino($arrIdRepositorio, InfraDTO::$OPER_IN);
    $objTramiteDTO->setNumIdEstruturaDestino($arrIdUnidadePen, InfraDTO::$OPER_IN);
    $objTramiteDTO->setStrStaTipoTramite(ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO);
    $objTramiteDTO->setStrStaTipoProtocolo(ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO);

    $arrIdProcedimentoPorDestino = [];
    $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
    foreach ($objTramiteBD->listar($objTramiteDTO) as $objTramiteEncontradoDTO) {
      $strChaveDestino = self::montarChaveDestino(
          $objTramiteEncontradoDTO->getNumIdRepositorioDestino(),
          $objTramiteEncontradoDTO->getNumIdEstruturaDestino()
      );
      if (!array_key_exists($strChaveDestino, $arrDestinosValidos)) {
        continue;
      }

      $arrIdProcedimentoPorDestino[$strChaveDestino][(int) $objTramiteEncontradoDTO->getNumIdProcedimento()] = true;
    }

    return $arrIdProcedimentoPorDestino;
  }

  /**
   * Dentre os processos informados, os que foram enviados no modo aberto e sincronizado
   *
   * @param  array $arrIdProcedimento Processos candidatos
   * @return array Mapa [idProcedimento => true]
   */
  private function listarProcessosEnviadosAbertos(array $arrIdProcedimento)
  {
    if (empty($arrIdProcedimento)) {
      return [];
    }

    $numIdTarefa = ProcessoEletronicoRN::obterIdTarefaModulo(
        ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_ENVIO_MULTIPLOS_ORGAOS
    );
    $objAtividadeBD = new AtividadeBD($this->getObjInfraIBanco());

    // Em lotes para nao estourar o limite de expressoes do IN, como no restante do modulo
    $arrIdProcedimentoAberto = [];
    foreach (array_chunk($arrIdProcedimento, 500) as $arrIdProcedimentoLote) {
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDistinct(true);
      $objAtividadeDTO->retDblIdProtocolo();
      $objAtividadeDTO->setDblIdProtocolo($arrIdProcedimentoLote, InfraDTO::$OPER_IN);
      $objAtividadeDTO->setNumIdTarefa($numIdTarefa);

      foreach ($objAtividadeBD->listar($objAtividadeDTO) as $objAtividadeEncontradaDTO) {
        $arrIdProcedimentoAberto[(int) $objAtividadeEncontradaDTO->getDblIdProtocolo()] = true;
      }
    }

    return $arrIdProcedimentoAberto;
  }


    /**
     * Inicializa o obj do banco da Infra
     *
     * @return obj
     */
  protected function inicializarObjInfraIBanco()
    {
      return BancoSEI::getInstance();
  }

    /**
     * Método utilizado para listagem de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function listarConectado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_listar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->getObjInfraIBanco());
        return $objBD->listar($objDTO);
    } catch (Exception $e) {
        throw new InfraException('Módulo do Tramita: Erro listando Unidades.', $e);
    }
  }

    /**
     * Método utilizado para consulta de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function consultarControlado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_visualizar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->consultar($objDTO);
    } catch (Exception $e) {
        throw new InfraException('Módulo do Tramita: Erro consultar mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para alteração de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function alterarControlado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_atualizar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->alterar($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro alterando mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para cadastro de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function cadastrarConectado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_salvar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->cadastrar($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro cadastrando mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para exclusão de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function excluirControlado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_excluir',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->excluir($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro excluindo mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para contagem de unidades mapeadas
     *
     * @param  PenRestricaoEnvioComponentesDigitaisDTO $objUnidadeDTO
     * @return array
     * @throws InfraException
     */
  protected function contarConectado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->getObjInfraIBanco());
        return $objBD->contar($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro contando mapeamento de unidades.', $e);
    }
  }
}
