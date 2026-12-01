import type { Control, FieldValues, Path } from 'react-hook-form'
import {
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { PasswordInput } from '@/components/password-input'

/** A labelled shadcn form field (input or password) with its message. */
export function TextField<T extends FieldValues>({
  control,
  name,
  label,
  description,
  type = 'text',
  ...input
}: {
  control: Control<T>
  name: Path<T>
  label: string
  description?: string
  type?: string
} & Omit<React.ComponentProps<'input'>, 'name'>) {
  return (
    <FormField
      control={control}
      name={name}
      render={({ field }) => (
        <FormItem>
          <FormLabel>{label}</FormLabel>
          <FormControl>
            {type === 'password' ? (
              <PasswordInput {...input} {...field} value={field.value ?? ''} />
            ) : (
              <Input
                type={type}
                {...input}
                {...field}
                value={field.value ?? ''}
              />
            )}
          </FormControl>
          {description && <FormDescription>{description}</FormDescription>}
          <FormMessage />
        </FormItem>
      )}
    />
  )
}
