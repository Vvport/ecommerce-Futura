import { onBeforeUnmount, ref, watch, type Ref, type WatchSource } from 'vue'

/**
 * Busca dados e atualiza sozinho a cada `intervalMs` (o painel mostra o status em tempo real).
 * Recarrega também quando algum valor em `deps` muda (filtros, período...).
 */
export function usePoll<T>(fn: () => Promise<T>, intervalMs = 0, deps: WatchSource[] = []) {
  const data = ref<T | null>(null) as Ref<T | null>
  const error = ref<Error | null>(null)
  const loading = ref(false)
  let timer: ReturnType<typeof setInterval> | undefined
  let seq = 0

  const load = async () => {
    const mine = ++seq
    loading.value = true
    try {
      const r = await fn()
      if (mine === seq) {
        data.value = r
        error.value = null
      }
    } catch (e) {
      if (mine === seq) error.value = e as Error
    } finally {
      if (mine === seq) loading.value = false
    }
  }

  load()
  if (intervalMs) timer = setInterval(() => document.visibilityState === 'visible' && load(), intervalMs)
  if (deps.length) watch(deps, () => load())
  onBeforeUnmount(() => clearInterval(timer))

  return { data, error, loading, reload: load }
}
