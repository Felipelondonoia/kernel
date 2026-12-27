import { Volume2, Square } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Button } from '@/components/ui/button'
import { canSpeak, speak, stopSpeaking } from './speech'

/** Lectura en voz alta con la voz del navegador (ajuste del PIAR). No envía el texto a ningún servicio. */
export function ReadAloud({ text, label = 'Leer en voz alta' }: { text: string; label?: string }) {
  const [speaking, setSpeaking] = useState(false)
  useEffect(() => () => stopSpeaking(), [])
  if (!canSpeak()) return null
  return (
    <Button
      type="button"
      size="sm"
      variant="outline"
      className="h-7 gap-1 px-2 text-xs"
      aria-label={speaking ? 'Detener lectura' : label}
      onClick={() => {
        if (speaking) {
          stopSpeaking()
          setSpeaking(false)
        } else {
          setSpeaking(true)
          speak(text, () => setSpeaking(false))
        }
      }}
    >
      {speaking ? <Square className="size-3.5" /> : <Volume2 className="size-3.5" />} {speaking ? 'Detener' : 'Escuchar'}
    </Button>
  )
}
